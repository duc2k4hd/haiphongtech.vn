<?php

namespace App\Http\Controllers\Admins\StaffTracking;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffDailyCompletion;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffRoundRobinAllocation;
use App\Models\StaffTracking\StaffRoundRobinState;
use App\Services\StaffTracking\KpiCalculationService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Services\StaffTracking\RoundRobinDispatcherService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssignmentController extends Controller
{
    public function __construct(
        private readonly KpiCalculationService $kpiService,
        private readonly RoundRobinDispatcherService $roundRobin,
        private readonly PayoutAndWalletService $payoutService
    ) {
    }

    public function index()
    {
        $categories = Category::where('type', 'product')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
        $teams = StaffPersonnel::select('team')->distinct()->orderBy('team')->pluck('team');
        $classes = StaffPersonnel::select('class_code')->distinct()->orderBy('class_code')->pluck('class_code');
        $personnel = StaffPersonnel::orderBy('emp_code')->get(['emp_code', 'user_name', 'class_code', 'team']);

        return view('admins.pages.staff_tracking.assignments', compact('categories', 'teams', 'classes', 'personnel'));
    }

    public function apiList(Request $request): JsonResponse
    {
        $this->kpiService->autoExpireAssignments($this->payoutService);

        $query = StaffAssignment::query()->orderByDesc('id');
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('search')) {
            $kw = trim((string) $request->input('search'));
            $query->where('title', 'like', "%{$kw}%");
        }

        $assignments = $query->get();
        $rows = $assignments->map(function (StaffAssignment $assign) {
            [$sDate, $eDate] = KpiCalculationService::getPeriodDates(
                $assign->period_type,
                $assign->period_value,
                $assign->created_at?->toDateTimeString()
            );
            $arr = $assign->toArray();
            $arr['start_date'] = $sDate;
            $arr['end_date'] = $eDate;
            return $arr;
        });

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function apiStore(Request $request): JsonResponse
    {
        $request->validate([
            'title'             => 'required|string|max:255',
            'period_type'       => 'required|in:day,week,month,year',
            'period_value'      => 'required|string|max:30',
            'assign_scope'      => 'required|in:general,specific',
            'kpi_target'        => 'required|integer|min:1',
            'daily_links_limit' => 'required|integer|min:1|max:100',
        ]);

        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';
        $selection = (string) $request->input('product_selection', 'all');
        $productIds = is_array($request->input('product_ids')) ? implode(',', $request->input('product_ids')) : (string) $request->input('product_ids', '');
        $categoryIds = is_array($request->input('category_ids')) ? implode(',', $request->input('category_ids')) : (string) $request->input('category_ids', '');
        $phasesData = $request->input('phases_data');

        $allowedPaths = $this->kpiService->resolveAllowedPathsFromRule($selection, $productIds, $categoryIds, is_array($phasesData) ? $phasesData : null);
        $allowedStr = implode("\n", $allowedPaths);

        $assignment = StaffAssignment::create([
            'title'                => trim((string) $request->input('title')),
            'created_by'           => $adminName,
            'status'               => 'active',
            'period_type'          => $request->input('period_type'),
            'period_value'         => trim((string) $request->input('period_value')),
            'assign_scope'         => $request->input('assign_scope'),
            'target_type'          => $request->input('target_type', 'team'),
            'target_value'         => is_array($request->input('target_value')) ? implode(',', $request->input('target_value')) : (string) $request->input('target_value', ''),
            'product_selection'    => $selection,
            'product_ids'          => $productIds ?: null,
            'category_ids'         => $categoryIds ?: null,
            'allowed_paths'        => $allowedStr ?: null,
            'all_historical_paths' => $allowedStr ?: null,
            'phases_data'          => is_array($phasesData) ? $phasesData : null,
            'holidays'             => is_array($request->input('holidays')) ? $request->input('holidays') : [],
            'allow_sunday'         => $request->boolean('allow_sunday'),
            'allow_holiday'        => $request->boolean('allow_holiday'),
            'payout_rate'          => $request->filled('payout_rate') ? (float) $request->input('payout_rate') : null,
            'daily_links_limit'    => (int) $request->input('daily_links_limit', 10),
            'kpi_target'           => (int) $request->input('kpi_target', 1),
        ]);

        StaffTrackingConfig::bumpAssignVersion();
        Cache::forget('st_admin_dashboard_kpi_v1');

        return response()->json(['success' => true, 'message' => 'Đã giao nhiệm vụ KPI mới!', 'data' => $assignment], 201);
    }

    public function apiUpdate(Request $request, $id): JsonResponse
    {
        $assignment = StaffAssignment::with('snapshots')->findOrFail($id);

        if ($assignment->status === 'ended') {
            return response()->json(['success' => false, 'message' => 'Nhiệm vụ đã kết thúc, không được phép chỉnh sửa.'], 400);
        }

        // Cho phép chuyển trạng thái nhanh (active/paused/ended)
        if ($request->has('status_only') && $request->filled('status')) {
            $newStatus = (string) $request->input('status');
            if (!in_array($newStatus, ['active', 'paused', 'ended'], true)) {
                return response()->json(['success' => false, 'message' => 'Trạng thái không hợp lệ.'], 400);
            }
            $assignment->status = $newStatus;
            $assignment->save();
            if ($newStatus === 'ended') {
                $this->payoutService->calculateSingleAssignmentPayout($assignment);
            }
            StaffTrackingConfig::bumpAssignVersion();
            return response()->json(['success' => true, 'message' => 'Đã cập nhật trạng thái nhiệm vụ.', 'data' => $assignment]);
        }

        $request->validate([
            'title'             => 'required|string|max:255',
            'period_type'       => 'required|in:day,week,month,year',
            'period_value'      => 'required|string|max:30',
            'assign_scope'      => 'required|in:general,specific',
            'kpi_target'        => 'required|integer|min:1',
            'daily_links_limit' => 'required|integer|min:1|max:100',
        ]);

        $selection = (string) $request->input('product_selection', 'all');
        $productIds = is_array($request->input('product_ids')) ? implode(',', $request->input('product_ids')) : (string) $request->input('product_ids', '');
        $categoryIds = is_array($request->input('category_ids')) ? implode(',', $request->input('category_ids')) : (string) $request->input('category_ids', '');
        $phasesData = $request->input('phases_data');

        $ruleChanged = (
            (int) $assignment->kpi_target !== (int) $request->input('kpi_target') ||
            (string) $assignment->product_selection !== $selection ||
            (string) ($assignment->product_ids ?? '') !== $productIds ||
            (string) ($assignment->category_ids ?? '') !== $categoryIds
        );

        if ($ruleChanged) {
            $this->kpiService->saveRuleSnapshotBeforeUpdate($assignment);
        }

        $allowedPaths = $this->kpiService->resolveAllowedPathsFromRule($selection, $productIds, $categoryIds, is_array($phasesData) ? $phasesData : null);
        $allowedStr = implode("\n", $allowedPaths);

        $assignment->fill([
            'title'             => trim((string) $request->input('title')),
            'status'            => in_array($request->input('status'), ['active', 'paused', 'ended'], true) ? $request->input('status') : $assignment->status,
            'period_type'       => $request->input('period_type'),
            'period_value'      => trim((string) $request->input('period_value')),
            'assign_scope'      => $request->input('assign_scope'),
            'target_type'       => $request->input('target_type', 'team'),
            'target_value'      => is_array($request->input('target_value')) ? implode(',', $request->input('target_value')) : (string) $request->input('target_value', ''),
            'product_selection' => $selection,
            'product_ids'       => $productIds ?: null,
            'category_ids'      => $categoryIds ?: null,
            'allowed_paths'     => $allowedStr ?: null,
            'phases_data'       => is_array($phasesData) ? $phasesData : null,
            'holidays'          => is_array($request->input('holidays')) ? $request->input('holidays') : [],
            'allow_sunday'      => $request->boolean('allow_sunday'),
            'allow_holiday'     => $request->boolean('allow_holiday'),
            'payout_rate'       => $request->filled('payout_rate') ? (float) $request->input('payout_rate') : null,
            'daily_links_limit' => (int) $request->input('daily_links_limit', 10),
            'kpi_target'        => (int) $request->input('kpi_target', 1),
            'version'           => (int) $assignment->version + 1,
        ]);

        // Gộp thêm allowed_paths mới vào all_historical_paths
        $allHist = array_values(array_unique(array_merge(
            $this->kpiService->getAllHistoricalAllowedPaths($assignment),
            $allowedPaths
        )));
        $assignment->all_historical_paths = implode("\n", $allHist);
        $assignment->save();

        $this->payoutService->calculateSingleAssignmentPayout($assignment);
        StaffTrackingConfig::bumpAssignVersion();
        Cache::forget('st_admin_dashboard_kpi_v1');

        return response()->json(['success' => true, 'message' => 'Đã cập nhật nhiệm vụ KPI!', 'data' => $assignment]);
    }

    public function apiDestroy($id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        if ($assignment->status === 'ended') {
            return response()->json(['success' => false, 'message' => 'Nhiệm vụ đã kết thúc, không được phép xóa.'], 400);
        }
        $assignment->delete();
        StaffTrackingConfig::bumpAssignVersion();
        return response()->json(['success' => true, 'message' => 'Đã xóa nhiệm vụ.']);
    }

    /**
     * BR-009: Tìm kiếm & dán hàng loạt tối đa 100 mã sản phẩm khớp chính xác word-boundary.
     */
    public function apiSearchProducts(Request $request): JsonResponse
    {
        if ($request->filled('ids')) {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('ids')))));
            if (empty($ids)) {
                return response()->json([]);
            }
            $prods = Product::whereIn('id', $ids)->get(['id', 'name', 'sku']);
            return response()->json($prods->map(fn ($p) => [
                'value' => (string) $p->id,
                'text'  => ($p->sku ? "[{$p->sku}] " : '') . $p->name . " (#{$p->id})",
            ])->values());
        }

        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        // Tách nhiều mã theo dấu phẩy/xuống dòng/chấm phẩy/| hoặc khoảng trắng nếu giống danh sách mã
        $codes = preg_split('/[\r\n,;|]+/', $q);
        $codes = array_values(array_filter(array_map('trim', $codes)));
        if (count($codes) === 1 && str_contains($codes[0], ' ')) {
            $wsParts = preg_split('/\s+/', $codes[0]);
            $codeLikeCount = count(array_filter($wsParts, fn ($w) => preg_match('/[-_]/', $w) || (preg_match('/[a-zA-Z]/', $w) && preg_match('/\d/', $w))));
            if ($codeLikeCount >= 2) {
                $codes = array_values(array_filter($wsParts));
            }
        }
        $codes = array_slice(array_unique($codes), 0, 100);

        $matchesExactCode = static function (string $title, ?string $sku, string $code): bool {
            if ($sku !== null && strcasecmp(trim($sku), $code) === 0) {
                return true;
            }
            $escaped = preg_quote($code, '/');
            return (bool) preg_match("/(?<![a-zA-Z0-9\\-_]){$escaped}(?![a-zA-Z0-9\\-_])/i", $title);
        };

        if (count($codes) > 1) {
            $numericIds = array_values(array_filter(array_map('intval', array_filter($codes, 'is_numeric'))));
            $candidates = Product::where('status', 'active')
                ->where(function ($query) use ($codes, $numericIds) {
                    $query->whereIn('sku', $codes);
                    if (!empty($numericIds)) {
                        $query->orWhereIn('id', $numericIds);
                    }
                    foreach ($codes as $c) {
                        $query->orWhere('name', 'like', "%{$c}%");
                    }
                })
                ->select(['id', 'name', 'sku'])
                ->limit(300)
                ->get();

            $matched = $candidates->filter(function ($p) use ($codes, $matchesExactCode) {
                foreach ($codes as $code) {
                    if (is_numeric($code) && (int) $p->id === (int) $code) {
                        return true;
                    }
                    if ($matchesExactCode((string) $p->name, $p->sku, $code)) {
                        return true;
                    }
                }
                return false;
            });

            return response()->json($matched->map(fn ($p) => [
                'value' => (string) $p->id,
                'text'  => ($p->sku ? "[{$p->sku}] " : '') . $p->name . " (#{$p->id})",
            ])->values());
        }

        $single = $codes[0];
        $candidates = Product::where('status', 'active')
            ->where(function ($query) use ($single) {
                $query->where('sku', 'like', "%{$single}%")
                    ->orWhere('name', 'like', "%{$single}%");
                if (is_numeric($single)) {
                    $query->orWhere('id', (int) $single);
                }
            })
            ->select(['id', 'name', 'sku'])
            ->limit(60)
            ->get();

        $exact = $candidates->filter(fn ($p) => $matchesExactCode((string) $p->name, $p->sku, $single));
        $final = $exact->isNotEmpty() ? $exact : $candidates->take(25);

        return response()->json($final->map(fn ($p) => [
            'value' => (string) $p->id,
            'text'  => ($p->sku ? "[{$p->sku}] " : '') . $p->name . " (#{$p->id})",
        ])->values());
    }

    public function apiDetails($id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $report = $this->kpiService->buildWeeklyReportData($assignment);
        $today = StaffTrackingConfig::today();

        $staffRows = array_map(function ($r) use ($today, $assignment) {
            $todayDay = $r['days'][$today] ?? ['actual' => 0, 'credited' => 0, 'target' => $r['daily_limit'], 'is_done' => false, 'is_manual' => false];
            return [
                'emp_code'       => $r['emp_code'],
                'user_name'      => $r['user_name'],
                'class_code'     => $r['class_code'],
                'team'           => $r['team'],
                'phone'          => $r['phone'],
                'daily_limit'    => $r['daily_limit'],
                'payout_rate'    => $this->payoutService->resolveEffectivePayoutRate($assignment, new StaffPersonnel(['emp_code' => $r['emp_code'], 'phone' => $r['phone']])),
                'total_actual'   => $r['total_actual'],
                'total_achieved' => $r['total_achieved'],
                'manual_bonus'   => $r['manual_bonus'],
                'today_actual'   => $todayDay['actual'],
                'today_credited' => $todayDay['credited'],
                'today_is_done'  => $todayDay['is_done'],
                'today_is_manual'=> $todayDay['is_manual'],
            ];
        }, $report['rows']);

        return response()->json([
            'success'    => true,
            'assignment' => $assignment,
            'today'      => $today,
            'staff'      => $staffRows,
        ]);
    }

    public function apiStaffDetails($id, string $empCode): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])->firstOrFail();
        $stats = $this->kpiService->calcStaffDailyStats($assignment, $person->emp_code, $person);

        return response()->json([
            'success' => true,
            'person'  => $person,
            'stats'   => $stats,
        ]);
    }

    public function apiToggleManualDay(Request $request, $id, string $empCode): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $dateStr = trim((string) $request->input('date', StaffTrackingConfig::today()));
        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';

        $res = $this->kpiService->toggleManualDailyCompletion($assignment, $empCode, $dateStr, $adminName);
        $this->payoutService->calculateSingleAssignmentPayout($assignment);

        return response()->json([
            'success' => true,
            'action'  => $res['action'],
            'message' => $res['action'] === 'approved' ? "Đã duyệt hoàn thành thủ công ngày {$dateStr}." : "Đã hủy duyệt thủ công ngày {$dateStr}.",
        ]);
    }

    public function apiStaffSetting(Request $request, $id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $empCode = mb_strtolower(trim((string) $request->input('emp_code', '')), 'UTF-8');
        if ($empCode === '') {
            return response()->json(['success' => false, 'message' => 'Thiếu mã nhân viên.'], 400);
        }

        if ($request->has('daily_limit')) {
            $limits = (array) $assignment->staff_limits;
            $val = $request->input('daily_limit');
            if ($val === null || $val === '') {
                unset($limits[$empCode]);
            } else {
                $limits[$empCode] = max(1, (int) $val);
            }
            $assignment->staff_limits = $limits;
        }

        if ($request->has('payout_rate')) {
            $rates = (array) $assignment->staff_rates;
            $val = $request->input('payout_rate');
            if ($val === null || $val === '') {
                unset($rates[$empCode]);
            } else {
                $rates[$empCode] = max(0, (float) $val);
            }
            $assignment->staff_rates = $rates;
        }

        $assignment->save();
        $this->payoutService->calculateSingleAssignmentPayout($assignment);
        StaffTrackingConfig::bumpAssignVersion();

        return response()->json(['success' => true, 'message' => 'Đã cập nhật cấu hình riêng cho nhân sự.']);
    }

    public function apiExportData(Request $request, $id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $targetDays = max(1, (int) $request->input('target_days', 2));
        $data = $this->kpiService->buildWeeklyReportData($assignment, $targetDays);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function exportAssignmentCsv($id): StreamedResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $data = $this->kpiService->buildWeeklyReportData($assignment, 2);

        $response = new StreamedResponse(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fputs($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            $headers = ['Mã NV', 'Họ tên', 'Mã lớp', 'Team', 'SĐT', 'Thực chạy', 'Bù thủ công', 'Tổng KPI', 'Số tuần đạt'];
            foreach ($data['weeks'] as $wk) {
                $headers[] = $wk['label'];
            }
            fputcsv($handle, $headers);

            foreach ($data['rows'] as $r) {
                $row = [$r['emp_code'], $r['user_name'], $r['class_code'], $r['team'], $r['phone'], $r['total_actual'], $r['manual_bonus'], $r['total_achieved'], $r['passed_weeks']];
                foreach ($r['weeks'] as $ws) {
                    $row[] = "{$ws['completed_days']} ngày ({$ws['traffic']} lượt)" . ($ws['passed'] ? ' [ĐẠT]' : '');
                }
                fputcsv($handle, $row);
            }
            fclose($handle);
        });

        $filename = 'bao_cao_nhiem_vu_' . $assignment->id . '_' . date('Ymd_His') . '.csv';
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}\"");
        return $response;
    }

    public function apiRoundRobinStatus($id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $state = StaffRoundRobinState::where('assignment_id', $assignment->id)->first();
        $todayAllocs = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
            ->where('date', StaffTrackingConfig::today())
            ->get(['emp_code', 'allocated_paths']);

        return response()->json([
            'success'           => true,
            'state'             => $state,
            'today_allocations' => $todayAllocs,
            'source_count'      => count($this->roundRobin->getSourcePathsForAssignment($assignment)),
        ]);
    }

    public function apiRoundRobinReset($id): JsonResponse
    {
        $assignment = StaffAssignment::findOrFail($id);
        $this->roundRobin->resetRoundRobin($assignment);
        StaffTrackingConfig::bumpAssignVersion();

        return response()->json(['success' => true, 'message' => 'Đã reset con trỏ Round-Robin của nhiệm vụ.']);
    }

    /**
     * FR-015: Đồng bộ dữ liệu Nhân sự - Phân công - Payouts.
     */
    public function apiSync(): JsonResponse
    {
        $validPeople = StaffPersonnel::all()->keyBy(fn ($p) => mb_strtolower($p->emp_code, 'UTF-8'));
        $validEmpCodes = $validPeople->keys()->all();

        // Dọn dẹp daily_completions và unpaid payouts của nhân sự không còn tồn tại
        StaffDailyCompletion::whereNotIn(DB::raw('LOWER(emp_code)'), $validEmpCodes)->delete();
        StaffPayout::where('status', 'unpaid')
            ->where('paid_amount', '<=', 0)
            ->whereNotIn(DB::raw('LOWER(emp_code)'), $validEmpCodes)
            ->delete();

        // Đồng bộ user_name mới nhất vào payouts & lọc target_value emp_code
        foreach (StaffPayout::all() as $p) {
            $key = mb_strtolower($p->emp_code, 'UTF-8');
            if ($validPeople->has($key)) {
                $person = $validPeople->get($key);
                if ($p->user_name !== $person->user_name || $p->phone !== $person->phone) {
                    $p->update(['user_name' => $person->user_name, 'phone' => $person->phone]);
                }
            }
        }

        foreach (StaffAssignment::where('assign_scope', 'specific')->where('target_type', 'emp_code')->get() as $assign) {
            $parts = array_values(array_filter(array_map('trim', explode(',', (string) $assign->target_value))));
            $cleaned = array_values(array_filter($parts, fn ($c) => $validPeople->has(mb_strtolower($c, 'UTF-8'))));
            if (count($cleaned) !== count($parts)) {
                $assign->target_value = implode(',', $cleaned);
                $assign->save();
            }
        }

        StaffTrackingConfig::bumpAssignVersion();
        Cache::forget('st_admin_dashboard_kpi_v1');

        return response()->json(['success' => true, 'message' => 'Đã đồng bộ dữ liệu nhân sự, phân công và hoa hồng.']);
    }
}
