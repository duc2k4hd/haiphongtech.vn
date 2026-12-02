<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffTrafficLog;
use App\Models\StaffTracking\StaffWallet;
use App\Models\StaffTracking\StaffWalletTransaction;
use App\Models\User;
use App\Services\StaffTracking\KpiCalculationService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Services\StaffTracking\RoundRobinDispatcherService;
use App\Services\StaffTracking\TrackingIngestionService;
use App\Support\StaffTrackingConfig;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffTrackingTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdminUser(string $email = 'st-admin@haiphongtech.vn'): User
    {
        $user = new User([
            'name'     => 'ST Admin',
            'email'    => $email,
            'password' => bcrypt('secret123'),
        ]);
        $user->role = 'admin';
        $user->save();
        return $user;
    }

    private function createPersonnel(string $empCode = 'NV_TEST_01', string $classCode = 'LOP_TEST', string $team = 'TEAM_TEST', string $phone = '0901234567'): StaffPersonnel
    {
        return StaffPersonnel::create([
            'user_name'      => 'Nguyễn Văn Test',
            'emp_code'       => $empCode,
            'class_code'     => $classCode,
            'team'           => $team,
            'phone'          => $phone,
            'bank_code'      => 'BIDV',
            'account_number' => '1234567890',
            'account_name'   => 'NGUYEN VAN TEST',
        ]);
    }

    public function test_tc001_to_tc006_tracker_validation_bot_mobile_device_conflict_rate_limit(): void
    {
        StaffTrackingConfig::setMany([
            'st_onsite_threshold' => 30,
            'st_scroll_threshold' => 60,
            'st_rate_limit'       => 60,
        ]);

        $nv1 = $this->createPersonnel('NV_TC01', 'L1', 'TEAM_A');
        $nv2 = $this->createPersonnel('NV_TC02', 'L1', 'TEAM_A');

        $assign = StaffAssignment::create([
            'title'             => 'NV Test Tháng',
            'status'            => 'active',
            'period_type'       => 'month',
            'period_value'      => StaffTrackingConfig::now()->format('Y-m'),
            'assign_scope'      => 'specific',
            'target_type'       => 'team',
            'target_value'      => 'TEAM_A',
            'product_selection' => 'all',
            'daily_links_limit' => 10,
            'kpi_target'        => 50,
        ]);

        // TC-004: Chặn bot / webdriver
        $ch1 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resBot = $this->postJson('/api/tracking/v1/log', [
            'session_id'       => (string) Str::uuid(),
            'device_id'        => 'dev_test_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/test-sp-1/',
            'emp_code'         => $nv1->emp_code,
            'class_code'       => $nv1->class_code,
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'referrer'         => 'https://www.google.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch1,
            'webdriver_flag'   => true,
        ]);
        $resBot->assertStatus(200)->assertJson(['success' => false, 'reason' => 'bot']);

        // TC-002: Không có Google referrer -> missing_requirements
        $ch2 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resNoGoogle = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/125.0.0.0 Safari/537.36',
        ])->postJson('/api/tracking/v1/log', [
            'session_id'       => (string) Str::uuid(),
            'device_id'        => 'dev_test_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/test-sp-1/',
            'emp_code'         => $nv1->emp_code,
            'class_code'       => $nv1->class_code,
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'referrer'         => 'https://facebook.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch2,
            'webdriver_flag'   => false,
        ]);
        $resNoGoogle->assertStatus(200)->assertJson(['success' => false, 'reason' => 'missing_requirements']);

        // TC-001 & TC-005: Mobile Safari iOS hợp lệ -> 201
        $ch3 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resOk = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
        ])->postJson('/api/tracking/v1/log', [
            'session_id'       => (string) Str::uuid(),
            'device_id'        => 'dev_mobile_shared',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/test-sp-1/',
            'emp_code'         => $nv1->emp_code,
            'class_code'       => $nv1->class_code,
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'initial_referrer' => 'https://www.google.com.vn/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 12]],
            'challenge'        => $ch3,
            'webdriver_flag'   => false,
        ]);
        $resOk->assertStatus(201)->assertJson(['success' => true]);

        // TC-006: Rate limit trong 60s -> 429
        $ch4 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resRate = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/125.0.0.0 Safari/537.36',
        ])->postJson('/api/tracking/v1/log', [
            'session_id'       => (string) Str::uuid(),
            'device_id'        => 'dev_other',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/test-sp-2/',
            'emp_code'         => $nv1->emp_code,
            'class_code'       => $nv1->class_code,
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'referrer'         => 'https://www.google.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch4,
            'webdriver_flag'   => false,
        ]);
        $resRate->assertStatus(429)->assertJson(['success' => false, 'reason' => 'rate_limited']);

        // TC-003: Trùng thiết bị giữa NV1 và NV2 trên cùng assignment/path trong ngày -> device_conflict_same_mission
        $chkConflict = $this->postJson('/api/tracking/v1/check-mission', [
            'url'        => 'https://haiphongtech.vn/product/test-sp-1/',
            'emp_code'   => $nv2->emp_code,
            'class_code' => $nv2->class_code,
            'device_id'  => 'dev_mobile_shared',
        ]);
        $chkConflict->assertStatus(200)->assertJson(['success' => false, 'reason' => 'device_conflict_same_mission']);
    }

    public function test_tc007_cyclic_round_robin_no_duplicates(): void
    {
        $p1 = $this->createPersonnel('NV_RR_1', 'L_RR', 'TEAM_RR');
        $p2 = $this->createPersonnel('NV_RR_2', 'L_RR', 'TEAM_RR');

        $prodIds = Product::where('status', 'active')->orderBy('id')->limit(25)->pluck('id')->all();
        if (count($prodIds) < 20) {
            $this->markTestSkipped('Không đủ sản phẩm active trong DB test để kiểm tra Round-Robin.');
        }

        $assign = StaffAssignment::create([
            'title'             => 'RR Test',
            'status'            => 'active',
            'period_type'       => 'month',
            'period_value'      => StaffTrackingConfig::now()->format('Y-m'),
            'assign_scope'      => 'specific',
            'target_type'       => 'team',
            'target_value'      => 'TEAM_RR',
            'product_selection' => 'random_custom',
            'product_ids'       => implode(',', $prodIds),
            'daily_links_limit' => 10,
            'kpi_target'        => 100,
        ]);

        $rr = app(RoundRobinDispatcherService::class);
        $today = StaffTrackingConfig::today();
        $links1 = $rr->getDailyPaths($assign, $today, $p1->emp_code);
        $links2 = $rr->getDailyPaths($assign, $today, $p2->emp_code);

        $this->assertCount(10, $links1);
        $this->assertCount(10, $links2);
        $this->assertEmpty(array_intersect($links1, $links2), '2 nhân sự không được trùng link trong ngày');
    }

    public function test_tc009_tc010_tc011_manual_day_six_tier_payout_and_wallet_diff(): void
    {
        StaffTrackingConfig::setMany(['st_payout_per_kpi' => 200]);

        $nv = $this->createPersonnel('NV_PAY_01', 'L_PAY', 'TEAM_PAY', '0909999888');
        $nv->update(['custom_rate' => 400]);

        $assign = StaffAssignment::create([
            'title'             => 'Payout Test',
            'status'            => 'active',
            'period_type'       => 'month',
            'period_value'      => StaffTrackingConfig::now()->format('Y-m'),
            'assign_scope'      => 'specific',
            'target_type'       => 'emp_code',
            'target_value'      => $nv->emp_code,
            'product_selection' => 'all',
            'payout_rate'       => 300,
            'staff_rates'       => ['nv_pay_01' => 500],
            'daily_links_limit' => 10,
            'kpi_target'        => 100,
        ]);

        $kpi = app(KpiCalculationService::class);
        $paySvc = app(PayoutAndWalletService::class);
        $today = StaffTrackingConfig::today();

        // TC-009: Duyệt thủ công ngày hôm nay -> đạt đủ 10
        $kpi->toggleManualDailyCompletion($assign, $nv->emp_code, $today, 'AdminTest');
        $stats = $kpi->calcStaffDailyStats($assign, $nv->emp_code, $nv);
        $this->assertEquals(10, $stats['total_achieved']);

        // TC-010: Đơn giá ưu tiên cao nhất là staff_rates = 500
        $payouts = $paySvc->calculateSingleAssignmentPayout($assign);
        $this->assertCount(1, $payouts);
        $payout = $payouts[0];
        $this->assertEquals(500.0, (float) $payout->payout_rate);
        $this->assertEquals(5000.0, (float) $payout->amount);

        // TC-011: Trả đợt 1 (5.000đ), sau đó thêm thưởng tăng lên 8.000đ -> chỉ cộng thêm +3.000đ vào ví
        $paySvc->markPayoutPaid($payout, 'TX_DOT_1');
        $wallet = StaffWallet::where('emp_code', $nv->emp_code)->first();
        $this->assertEquals(5000.0, (float) $wallet->available_balance);

        $assign->update(['staff_rates' => ['nv_pay_01' => 800]]);
        $payouts2 = $paySvc->calculateSingleAssignmentPayout($assign->fresh());
        $this->assertEquals('unpaid', $payouts2[0]->status);
        $this->assertEquals(8000.0, (float) $payouts2[0]->amount);

        $paySvc->markPayoutPaid($payouts2[0], 'TX_DOT_2');
        $wallet->refresh();
        $this->assertEquals(8000.0, (float) $wallet->available_balance);
        $this->assertEquals(2, StaffWalletTransaction::where('emp_code', $nv->emp_code)->where('transaction_type', 'task_reward')->count());
    }

    public function test_tc008_and_tc015_rule_snapshot_and_exact_product_search(): void
    {
        $admin = $this->createAdminUser('snap-admin@haiphongtech.vn');
        StaffTrackingConfig::setMany(['st_allowed_admins' => '']);

        $prodA = Product::where('status', 'active')->orderBy('id')->first();
        if (!$prodA) {
            $this->markTestSkipped('Không có sản phẩm active trong DB test.');
        }

        // TC-008: Tạo nhiệm vụ với SP A, sửa sang SP khác -> snapshot được lưu và giữ path cũ trong all_historical_paths
        $assign = StaffAssignment::create([
            'title'                => 'Snapshot Test',
            'status'               => 'active',
            'period_type'          => 'month',
            'period_value'         => StaffTrackingConfig::now()->format('Y-m'),
            'assign_scope'         => 'general',
            'product_selection'    => 'custom',
            'product_ids'          => (string) $prodA->id,
            'allowed_paths'        => "/product/{$prodA->slug}/",
            'all_historical_paths' => "/product/{$prodA->slug}/",
            'daily_links_limit'    => 10,
            'kpi_target'           => 20,
        ]);

        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')
            ->putJson("/admin/api/staff-tracking/assignments/{$assign->id}", [
                'title'             => 'Snapshot Test Updated',
                'period_type'       => 'month',
                'period_value'      => StaffTrackingConfig::now()->format('Y-m'),
                'assign_scope'      => 'general',
                'product_selection' => 'all',
                'kpi_target'        => 30,
                'daily_links_limit' => 10,
            ])
            ->assertStatus(200);

        $assign->refresh();
        $this->assertEquals(1, $assign->snapshots()->count());
        $this->assertStringContainsString("/product/{$prodA->slug}/", (string) $assign->all_historical_paths);

        // TC-015: Tìm kiếm khớp chính xác SKU
        if (!empty($prodA->sku)) {
            $resSearch = $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
                ->actingAs($admin, 'admin')
                ->getJson('/admin/api/staff-tracking/products/search?q=' . urlencode($prodA->sku));
            $resSearch->assertStatus(200);
            $values = collect($resSearch->json())->pluck('value')->all();
            $this->assertContains((string) $prodA->id, $values);
        }
    }

    public function test_tc012_tc013_tc014_webhook_idempotency_ended_lock_and_admin_permission(): void
    {
        $admin = $this->createAdminUser('allowed-st@haiphongtech.vn');
        StaffTrackingConfig::setMany([
            'st_allowed_admins'       => 'allowed-st@haiphongtech.vn',
            'st_sepay_webhook_secret' => 'test_secret_123',
        ]);

        // TC-014: Admin không nằm trong st_allowed_admins -> 403
        $otherAdmin = $this->createAdminUser('blocked-st@haiphongtech.vn');
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($otherAdmin, 'admin')
            ->getJson('/admin/api/staff-tracking/assignments')
            ->assertStatus(403);

        // Admin được cấp phép -> 200 & render 6 trang admin thành công
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/dashboard')->assertStatus(200);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/logs')->assertStatus(200);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/personnel')->assertStatus(200);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/assignments')->assertStatus(200);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/payouts')->assertStatus(200);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')->get('/admin/staff-tracking/settings')->assertStatus(200);

        // TC-013: Nhiệm vụ ended không cho sửa/xóa -> 400
        $endedAssign = StaffAssignment::create([
            'title'             => 'Ended Assign',
            'status'            => 'ended',
            'period_type'       => 'month',
            'period_value'      => '2026-10',
            'assign_scope'      => 'general',
            'product_selection' => 'all',
            'daily_links_limit' => 10,
            'kpi_target'        => 10,
        ]);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')
            ->putJson("/admin/api/staff-tracking/assignments/{$endedAssign->id}", ['title' => 'Edit'])
            ->assertStatus(400);
        $this->withoutMiddleware(\App\Http\Middleware\AdminSessionMiddleware::class)
            ->actingAs($admin, 'admin')
            ->deleteJson("/admin/api/staff-tracking/assignments/{$endedAssign->id}")
            ->assertStatus(400);

        // TC-012: Webhook SePay idempotency chống cộng 2 lần
        $nv = $this->createPersonnel('NV_WH_01', 'L_WH', 'TEAM_WH');
        $payout = StaffPayout::create([
            'emp_code'      => $nv->emp_code,
            'user_name'     => $nv->user_name,
            'phone'         => $nv->phone,
            'assignment_id' => $endedAssign->id,
            'period_type'   => 'month',
            'period_value'  => '2026-10',
            'kpi_target'    => 10,
            'kpi_achieved'  => 10,
            'payout_rate'   => 1000,
            'amount'        => 10000,
            'paid_amount'   => 0,
            'status'        => 'unpaid',
            'bidv_order_id' => 'HPTORDER999',
            'qr_expires_at' => StaffTrackingConfig::now()->addMinutes(10),
        ]);

        $payload = [
            'id'             => 'SEPAY_TX_999',
            'transferAmount' => 10000,
            'content'        => 'TT HPTORDER999',
        ];
        $this->withHeaders(['Authorization' => 'Apikey test_secret_123'])
            ->postJson('/api/staff-tracking/v1/sepay-webhook', $payload)
            ->assertStatus(200);
        $this->withHeaders(['Authorization' => 'Apikey test_secret_123'])
            ->postJson('/api/staff-tracking/v1/sepay-webhook', $payload)
            ->assertStatus(200)
            ->assertJson(['message' => 'Duplicate ignored']);

        $wallet = StaffWallet::where('emp_code', $nv->emp_code)->first();
        $this->assertEquals(10000.0, (float) $wallet->available_balance);
    }
}
