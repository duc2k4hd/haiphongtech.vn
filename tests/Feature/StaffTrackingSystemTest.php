<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffWallet;
use App\Models\StaffTracking\StaffWalletTransaction;
use App\Models\User;
use App\Services\StaffTracking\KpiCalculationService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Services\StaffTracking\RoundRobinDispatcherService;
use App\Support\StaffTrackingConfig;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffTrackingSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        StaffTrackingConfig::setMany([
            'st_onsite_threshold'     => 30,
            'st_scroll_threshold'     => 60,
            'st_rate_limit'           => 60,
            'st_payout_per_kpi'       => 200,
            'st_allowed_admins'       => '',
            'st_sepay_webhook_secret' => 'test_secret_123',
        ]);
    }

    private function createAdminUser(string $email = 'admin_st@test.local'): User
    {
        $user = new User([
            'name'     => 'Admin ST',
            'email'    => $email,
            'password' => Hash::make('password'),
        ]);
        $user->role = 'admin';
        $user->save();
        return $user;
    }

    private function createPerson(string $empCode = 'NV001', string $classCode = 'LOP1', string $team = 'TeamA', string $phone = '0901111222'): StaffPersonnel
    {
        return StaffPersonnel::create([
            'user_name'  => 'Nguyen Van A',
            'emp_code'   => $empCode,
            'class_code' => $classCode,
            'team'       => $team,
            'phone'      => $phone,
        ]);
    }

    private function createActiveAssignment(array $overrides = []): StaffAssignment
    {
        return StaffAssignment::create(array_merge([
            'title'             => 'Nhiem vu Test',
            'created_by'        => 'Admin',
            'status'            => 'active',
            'period_type'       => 'month',
            'period_value'      => StaffTrackingConfig::now()->format('Y-m'),
            'assign_scope'      => 'general',
            'target_type'       => 'team',
            'target_value'      => '',
            'product_selection' => 'all',
            'allow_sunday'      => true,
            'allow_holiday'     => true,
            'daily_links_limit' => 10,
            'kpi_target'        => 100,
        ], $overrides));
    }

    public function test_tc001_tc002_tc004_tc005_tc006_traffic_ingestion_and_anti_bot(): void
    {
        $this->createPerson('NV001', 'LOP1', 'TeamA');
        $assign = $this->createActiveAssignment();

        $desktopUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36';
        $mobileUa  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

        // TC-002: Không qua Google referrer -> missing_requirements
        $ch1 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resNoGoogle = $this->withHeaders(['User-Agent' => $desktopUa])->postJson('/api/tracking/v1/log', [
            'session_id'       => 'sess-1',
            'device_id'        => 'dev_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/sp-1/',
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'emp_code'         => 'NV001',
            'class_code'       => 'LOP1',
            'referrer'         => '',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch1,
        ]);
        $resNoGoogle->assertStatus(200)->assertJson(['success' => false, 'reason' => 'missing_requirements']);

        // TC-004: Webdriver flag / HeadlessChrome -> bot
        $ch2 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resBot = $this->withHeaders(['User-Agent' => 'HeadlessChrome/120.0'])->postJson('/api/tracking/v1/log', [
            'session_id'       => 'sess-2',
            'device_id'        => 'dev_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/sp-1/',
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'emp_code'         => 'NV001',
            'class_code'       => 'LOP1',
            'referrer'         => 'https://www.google.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch2,
            'webdriver_flag'   => true,
        ]);
        $resBot->assertStatus(200)->assertJson(['success' => false, 'reason' => 'bot']);

        // TC-005 (Mobile) & TC-001 (Valid): Safari iOS qua Google -> 201 Created
        $ch3 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resOk = $this->withHeaders(['User-Agent' => $mobileUa])->postJson('/api/tracking/v1/log', [
            'session_id'       => 'sess-3',
            'device_id'        => 'dev_mobile_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/sp-1/',
            'duration_seconds' => 40,
            'max_scroll'       => 75,
            'emp_code'         => 'NV001',
            'class_code'       => 'LOP1',
            'referrer'         => 'https://www.google.com/',
            'events'           => [
                ['type' => 'scroll', 'data' => ['depth' => 40], 'offset' => 5],
                ['type' => 'scroll', 'data' => ['depth' => 75], 'offset' => 20],
            ],
            'challenge'        => $ch3,
            'webdriver_flag'   => false,
        ]);
        $resOk->assertStatus(201)->assertJson(['success' => true]);

        // TC-006: Rate limit trong 60s -> 429 rate_limited
        $ch4 = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $resRate = $this->withHeaders(['User-Agent' => $mobileUa])->postJson('/api/tracking/v1/log', [
            'session_id'       => 'sess-4',
            'device_id'        => 'dev_mobile_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/sp-2/',
            'duration_seconds' => 40,
            'max_scroll'       => 75,
            'emp_code'         => 'NV001',
            'class_code'       => 'LOP1',
            'referrer'         => 'https://www.google.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 75], 'offset' => 20]],
            'challenge'        => $ch4,
        ]);
        $resRate->assertStatus(429)->assertJson(['success' => false, 'reason' => 'rate_limited']);
    }

    public function test_tc003_device_conflict_same_mission(): void
    {
        $this->createPerson('NV001', 'LOP1', 'TeamA');
        $this->createPerson('NV002', 'LOP1', 'TeamA', '0903333444');
        $assign = $this->createActiveAssignment();

        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36';
        $ch = $this->getJson('/api/tracking/v1/challenge')->json('token');
        $this->withHeaders(['User-Agent' => $ua])->postJson('/api/tracking/v1/log', [
            'session_id'       => 'sess-dc-1',
            'device_id'        => 'dev_shared_1',
            'assignment_id'    => $assign->id,
            'url'              => 'https://haiphongtech.vn/product/sp-dc/',
            'duration_seconds' => 35,
            'max_scroll'       => 80,
            'emp_code'         => 'NV001',
            'class_code'       => 'LOP1',
            'referrer'         => 'https://www.google.com/',
            'events'           => [['type' => 'scroll', 'data' => ['depth' => 80], 'offset' => 10]],
            'challenge'        => $ch,
        ])->assertStatus(201);

        // NV002 dùng cùng device_id check-mission trên cùng assignment/link -> device_conflict_same_mission
        $chk = $this->postJson('/api/tracking/v1/check-mission', [
            'url'        => 'https://haiphongtech.vn/product/sp-dc/',
            'emp_code'   => 'NV002',
            'class_code' => 'LOP1',
            'device_id'  => 'dev_shared_1',
        ]);
        $chk->assertStatus(200)->assertJson(['success' => false, 'reason' => 'device_conflict_same_mission']);
    }

    public function test_tc007_cyclic_round_robin_no_overlap(): void
    {
        $this->createPerson('RR01', 'LOP_RR', 'TeamRR');
        $this->createPerson('RR02', 'LOP_RR', 'TeamRR', '0908888999');

        $prodIds = [];
        for ($i = 1; $i <= 25; $i++) {
            $p = Product::create([
                'name'   => "SP RR {$i}",
                'slug'   => "sp-rr-{$i}-" . uniqid(),
                'sku'    => "SKU-RR-{$i}",
                'price'  => 100000,
                'status' => 'active',
            ]);
            $prodIds[] = $p->id;
        }

        $assign = $this->createActiveAssignment([
            'assign_scope'      => 'specific',
            'target_type'       => 'class_code',
            'target_value'      => 'LOP_RR',
            'product_selection' => 'random_custom',
            'product_ids'       => implode(',', $prodIds),
            'daily_links_limit' => 10,
        ]);

        /** @var RoundRobinDispatcherService $rr */
        $rr = app(RoundRobinDispatcherService::class);
        $today = StaffTrackingConfig::today();

        $paths1 = $rr->getDailyPaths($assign, $today, 'RR01');
        $paths2 = $rr->getDailyPaths($assign, $today, 'RR02');

        $this->assertCount(10, $paths1);
        $this->assertCount(10, $paths2);
        $this->assertEmpty(array_intersect($paths1, $paths2));
    }

    public function test_tc008_tc009_rule_snapshot_and_manual_day_completion(): void
    {
        $person = $this->createPerson('NV_MAN', 'LOP_M', 'TeamM');
        $assign = $this->createActiveAssignment([
            'assign_scope'      => 'specific',
            'target_type'       => 'emp_code',
            'target_value'      => 'NV_MAN',
            'product_selection' => 'custom',
            'allowed_paths'     => "/product/sp-a/",
            'daily_links_limit' => 10,
        ]);

        /** @var KpiCalculationService $kpi */
        $kpi = app(KpiCalculationService::class);

        // TC-008: Save snapshot khi đổi rule
        $kpi->saveRuleSnapshotBeforeUpdate($assign);
        $this->assertDatabaseHas('st_assignment_rule_snapshots', ['assignment_id' => $assign->id]);

        // TC-009: Toggle manual completion ngày hôm nay -> đạt 10/10 & ẩn link trên dashboard
        $today = StaffTrackingConfig::today();
        $res = $kpi->toggleManualDailyCompletion($assign, $person->emp_code, $today, 'AdminTest');
        $this->assertEquals('approved', $res['action']);

        $stats = $kpi->calcStaffDailyStats($assign, $person->emp_code, $person);
        $this->assertEquals(10, $stats['total_achieved']);
        $this->assertTrue($stats['days'][$today]['is_manual']);
    }

    public function test_tc010_tc011_tc012_payout_6_tiers_wallet_and_webhook_idempotency(): void
    {
        $person = StaffPersonnel::create([
            'user_name'   => 'Nguyen Pay',
            'emp_code'    => 'NV_PAY',
            'class_code'  => 'LOP_P',
            'team'        => 'TeamP',
            'phone'       => '0907777666',
            'custom_rate' => 400,
        ]);

        $assign = $this->createActiveAssignment([
            'assign_scope'      => 'specific',
            'target_type'       => 'emp_code',
            'target_value'      => 'NV_PAY',
            'payout_rate'       => 300,
            'staff_rates'       => ['nv_pay' => 500],
            'daily_links_limit' => 60,
        ]);

        /** @var PayoutAndWalletService $payoutSvc */
        $payoutSvc = app(PayoutAndWalletService::class);

        // TC-010: Tầng 1 staff_rates = 500
        $this->assertEquals(500.0, $payoutSvc->resolveEffectivePayoutRate($assign, $person));
        $assign->staff_rates = [];
        // Tầng 2 custom_rate = 400
        $this->assertEquals(400.0, $payoutSvc->resolveEffectivePayoutRate($assign, $person));

        // TC-011: Trả Đợt 1 = 30.000đ, sau đó tăng lên 45.000đ -> trả tiếp -> ví cộng đúng +15.000đ
        $payout = StaffPayout::create([
            'emp_code'      => 'NV_PAY',
            'user_name'     => 'Nguyen Pay',
            'phone'         => '0907777666',
            'assignment_id' => $assign->id,
            'period_type'   => $assign->period_type,
            'period_value'  => $assign->period_value,
            'kpi_target'    => 100,
            'kpi_achieved'  => 60,
            'payout_rate'   => 500,
            'amount'        => 30000,
            'status'        => 'unpaid',
        ]);
        $payoutSvc->markPayoutPaid($payout);

        $wallet = StaffWallet::where('emp_code', 'NV_PAY')->first();
        $this->assertEquals(30000.0, (float) $wallet->available_balance);

        // Tăng lên 45.000đ (unpaid) và thanh toán qua SePay webhook (TC-012)
        $payout->refresh();
        $payout->update([
            'kpi_achieved'  => 90,
            'amount'        => 45000,
            'status'        => 'unpaid',
            'bidv_order_id' => 'HPT_ORDER_999',
        ]);

        // Gửi Webhook SePay 2 lần trùng mã giao dịch -> chỉ cộng +15.000đ đúng 1 lần
        $webhookPayload = ['id' => 'SEPAY_TX_999', 'transferAmount' => 15000, 'content' => 'Thanh toan HPT_ORDER_999'];
        $this->withHeaders(['Authorization' => 'Apikey test_secret_123'])
            ->postJson('/api/staff-tracking/v1/sepay-webhook', $webhookPayload)
            ->assertStatus(200);
        $this->withHeaders(['Authorization' => 'Apikey test_secret_123'])
            ->postJson('/api/staff-tracking/v1/sepay-webhook', $webhookPayload)
            ->assertStatus(200);

        $wallet->refresh();
        $this->assertEquals(45000.0, (float) $wallet->available_balance);
        $this->assertEquals(2, StaffWalletTransaction::where('emp_code', 'NV_PAY')->where('transaction_type', 'task_reward')->count());
    }

    public function test_tc013_tc014_tc015_permissions_ended_lock_and_exact_product_search(): void
    {
        $admin = $this->createAdminUser('allowed@test.local');
        StaffTrackingConfig::setMany(['st_allowed_admins' => 'only_boss@test.local']);

        // TC-014: Admin không nằm trong st_allowed_admins -> 403
        $this->withoutMiddleware([\App\Http\Middleware\AdminSessionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
            ->actingAs($admin, 'admin')
            ->getJson('/admin/api/staff-tracking/assignments')
            ->assertStatus(403);

        StaffTrackingConfig::setMany(['st_allowed_admins' => 'allowed@test.local']);

        // TC-013: Ended assignment không cho sửa/xóa -> 400
        $ended = $this->createActiveAssignment(['status' => 'ended']);
        $this->withoutMiddleware([\App\Http\Middleware\AdminSessionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
            ->actingAs($admin, 'admin')
            ->putJson("/admin/api/staff-tracking/assignments/{$ended->id}", [
                'title'             => 'Sua',
                'period_type'       => 'month',
                'period_value'      => '2026-12',
                'assign_scope'      => 'general',
                'kpi_target'        => 50,
                'daily_links_limit' => 10,
            ])
            ->assertStatus(400);

        // TC-015: Tìm kiếm khớp chính xác nhiều mã (PRL30-15DP không lẫn PRL30-15DP2)
        Product::create(['name' => 'Cam bien PRL30-15DP', 'slug' => 'prl30-15dp-' . uniqid(), 'sku' => 'PRL30-15DP', 'price' => 100, 'status' => 'active']);
        Product::create(['name' => 'Cam bien PRL30-15DP2', 'slug' => 'prl30-15dp2-' . uniqid(), 'sku' => 'PRL30-15DP2', 'price' => 100, 'status' => 'active']);
        Product::create(['name' => 'Nguon SPB-120-24', 'slug' => 'spb-120-24-' . uniqid(), 'sku' => 'SPB-120-24', 'price' => 100, 'status' => 'active']);

        $res = $this->withoutMiddleware([\App\Http\Middleware\AdminSessionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
            ->actingAs($admin, 'admin')
            ->getJson('/admin/api/staff-tracking/products/search?q=PRL30-15DP,%20SPB-120-24');
        $res->assertStatus(200);
        $texts = collect($res->json())->pluck('text')->implode(' | ');
        $this->assertStringContainsString('PRL30-15DP', $texts);
        $this->assertStringContainsString('SPB-120-24', $texts);
        $this->assertStringNotContainsString('PRL30-15DP2', $texts);
    }
}
