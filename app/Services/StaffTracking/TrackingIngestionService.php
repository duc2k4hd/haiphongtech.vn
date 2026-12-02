<?php

namespace App\Services\StaffTracking;

use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffBehaviorLog;
use App\Models\StaffTracking\StaffDailyCompletion;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffTrafficLog;
use App\Support\StaffTrackingConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TrackingIngestionService
{
    public function __construct(
        private readonly KpiCalculationService $kpiService,
        private readonly RoundRobinDispatcherService $roundRobin,
        private readonly PayoutAndWalletService $payoutService
    ) {
    }

    public function issueChallenge(): string
    {
        $token = bin2hex(random_bytes(20));
        Cache::put("st_challenge_{$token}", 1, 1800); // TTL 30 phút
        return $token;
    }

    public function consumeChallenge(?string $token): bool
    {
        $clean = trim((string) $token);
        if ($clean === '') {
            return false;
        }
        return (bool) Cache::pull("st_challenge_{$clean}");
    }

    /**
     * BR-003: Kiểm tra rate limit theo (ip, emp_code).
     */
    public function isRateLimited(string $ip, ?string $empCode = null): bool
    {
        $window = StaffTrackingConfig::getInt('st_rate_limit', 60);
        if ($window <= 0) {
            return false;
        }
        $since = StaffTrackingConfig::now()->subSeconds($window);

        $query = StaffTrafficLog::where('ip', $ip)->where('created_at', '>=', $since);
        if ($empCode !== null && trim($empCode) !== '') {
            $query->whereRaw('LOWER(emp_code) = ?', [mb_strtolower(trim($empCode), 'UTF-8')]);
        }

        return $query->exists();
    }

    /**
     * BR-003: Kiểm tra nhân sự đã chạy hợp lệ đường dẫn này hôm nay chưa.
     */
    public function isLinkDoneToday(string $empCode, string $pagePath): bool
    {
        $today = StaffTrackingConfig::today();
        $normPath = StaffTrackingConfig::normalizePath($pagePath);

        return StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower(trim($empCode), 'UTF-8')])
            ->where('page_path', $normPath)
            ->where('created_at', '>=', $today . ' 00:00:00')
            ->where('created_at', '<=', $today . ' 23:59:59')
            ->exists();
    }

    /**
     * BR-003: Kiểm tra xung đột thiết bị (cùng device_id nhưng khác emp_code trên cùng page_path hoặc assignment_id trong ngày).
     */
    public function isDeviceConflictForMission(string $deviceId, string $empCode, string $pagePath, ?int $assignmentId = null): bool
    {
        $dev = trim($deviceId);
        if ($dev === '') {
            return false;
        }
        $today = StaffTrackingConfig::today();
        $normPath = StaffTrackingConfig::normalizePath($pagePath);
        $empLower = mb_strtolower(trim($empCode), 'UTF-8');

        return StaffTrafficLog::where('is_valid', true)
            ->where('device_id', $dev)
            ->whereRaw('LOWER(emp_code) != ?', [$empLower])
            ->where('created_at', '>=', $today . ' 00:00:00')
            ->where('created_at', '<=', $today . ' 23:59:59')
            ->where(function ($q) use ($normPath, $assignmentId) {
                $q->where('page_path', $normPath);
                if ($assignmentId !== null && $assignmentId > 0) {
                    $q->orWhere('assignment_id', $assignmentId);
                }
            })
            ->exists();
    }

    /**
     * FR-003: Kiểm tra điều kiện nhiệm vụ đầu phiên.
     */
    public function checkMission(array $input): array
    {
        $empCode   = trim((string) ($input['emp_code'] ?? ''));
        $classCode = trim((string) ($input['class_code'] ?? ''));
        $deviceId  = trim((string) ($input['device_id'] ?? ''));
        $url       = trim((string) ($input['url'] ?? '/'));
        $pagePath  = StaffTrackingConfig::normalizePath($url);

        if ($empCode === '' || $classCode === '') {
            return ['success' => false, 'reason' => 'invalid_staff_credentials'];
        }

        // Zero-trust: luôn tra cứu nhân sự trong DB
        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
            ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
            ->first();

        if (!$person) {
            return ['success' => false, 'reason' => 'invalid_staff_credentials'];
        }

        $this->kpiService->autoExpireAssignments($this->payoutService);

        $today = StaffTrackingConfig::today();

        // Chống trùng link hôm nay
        if ($this->isLinkDoneToday($person->emp_code, $pagePath)) {
            return ['success' => false, 'reason' => 'already_done_today'];
        }

        $activeAssignments = StaffAssignment::where('status', 'active')->orderByDesc('id')->get();
        if ($activeAssignments->isEmpty()) {
            return ['success' => false, 'reason' => 'no_assignments'];
        }

        $matching = [];
        foreach ($activeAssignments as $assign) {
            [$sDate, $eDate] = KpiCalculationService::getPeriodDates(
                $assign->period_type,
                $assign->period_value,
                $assign->created_at?->toDateTimeString()
            );
            if ($today < $sDate || $today > $eDate) {
                continue;
            }
            if (KpiCalculationService::personMatchesAssignment($person, $assign)) {
                $matching[] = $assign;
            }
        }

        if (empty($matching)) {
            return ['success' => false, 'reason' => 'no_assignments'];
        }

        $offReason = null;
        $hasSpecificMismatch = false;

        foreach ($matching as $assign) {
            if ($off = KpiCalculationService::isOffDay($assign, $today)) {
                $offReason = $off;
                continue;
            }

            if ($this->kpiService->isPathAllowedForStaffOnDate($assign, $pagePath, $person->emp_code, $today, false)) {
                if ($this->isDeviceConflictForMission($deviceId, $person->emp_code, $pagePath, $assign->id)) {
                    return ['success' => false, 'reason' => 'device_conflict_same_mission'];
                }

                return [
                    'success'       => true,
                    'reason'        => 'matched',
                    'assignment_id' => $assign->id,
                    'user_name'     => $person->user_name,
                    'team'          => $person->team,
                ];
            }

            $hasSpecificMismatch = true;
        }

        if ($offReason !== null && !$hasSpecificMismatch) {
            return ['success' => false, 'reason' => $offReason];
        }

        return [
            'success' => false,
            'reason'  => $hasSpecificMismatch ? 'specific_mismatch' : 'general_mismatch',
        ];
    }

    /**
     * FR-004: Tiếp nhận và ghi nhận phiên traffic.
     */
    public function ingestLog(array $input, string $ip, ?string $userAgent): array
    {
        $empCode   = trim((string) ($input['emp_code'] ?? ''));
        $classCode = trim((string) ($input['class_code'] ?? ''));
        $deviceId  = trim((string) ($input['device_id'] ?? ''));
        $url       = trim((string) ($input['url'] ?? '/'));
        $pagePath  = StaffTrackingConfig::normalizePath(!empty($input['page_path']) ? (string) $input['page_path'] : $url);

        // 1. Rate Limit (429)
        if ($this->isRateLimited($ip, $empCode)) {
            return ['http_code' => 429, 'success' => false, 'reason' => 'rate_limited'];
        }

        // 2. Bắt buộc & tiêu thụ Challenge token (Recommended Improvement #5)
        if (!$this->consumeChallenge($input['challenge'] ?? null)) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'bot'];
        }

        // 3. Anti-bot (webdriver_flag hoặc UA đáng ngờ)
        if (!empty($input['webdriver_flag']) || TrafficValidatorService::isSuspiciousUserAgent($userAgent)) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'bot'];
        }

        // 4. Zero-trust DB lookup
        if ($empCode === '' || $classCode === '') {
            return ['http_code' => 200, 'success' => false, 'reason' => 'invalid_staff_credentials'];
        }
        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($empCode, 'UTF-8')])
            ->whereRaw('LOWER(class_code) = ?', [mb_strtolower($classCode, 'UTF-8')])
            ->first();
        if (!$person) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'invalid_staff_credentials'];
        }

        $today = StaffTrackingConfig::today();
        $assignmentId = !empty($input['assignment_id']) ? (int) $input['assignment_id'] : null;

        // 5. Tìm assignment phù hợp nếu thiếu
        $assignment = $assignmentId ? StaffAssignment::find($assignmentId) : null;
        if (!$assignment || $assignment->status !== 'active') {
            $missionCheck = $this->checkMission([
                'emp_code'   => $person->emp_code,
                'class_code' => $person->class_code,
                'device_id'  => $deviceId,
                'url'        => $pagePath,
            ]);
            if (empty($missionCheck['success'])) {
                return ['http_code' => 200, 'success' => false, 'reason' => $missionCheck['reason'] ?? 'general_mismatch'];
            }
            $assignmentId = (int) $missionCheck['assignment_id'];
            $assignment = StaffAssignment::find($assignmentId);
        } else {
            if ($off = KpiCalculationService::isOffDay($assignment, $today)) {
                return ['http_code' => 200, 'success' => false, 'reason' => $off];
            }
            if (!$this->kpiService->isPathAllowedForStaffOnDate($assignment, $pagePath, $person->emp_code, $today, true)) {
                return ['http_code' => 200, 'success' => false, 'reason' => 'specific_mismatch'];
            }
        }

        // 6. Chống trùng ngày & xung đột thiết bị
        if ($this->isLinkDoneToday($person->emp_code, $pagePath)) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'already_done_today'];
        }
        if ($this->isDeviceConflictForMission($deviceId, $person->emp_code, $pagePath, $assignmentId)) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'device_conflict_same_mission'];
        }

        // 7. Traffic Validator 5 lớp (ghi đè user_name, team từ DB)
        $payload = [
            'user_name'        => $person->user_name,
            'emp_code'         => $person->emp_code,
            'class_code'       => $person->class_code,
            'team'             => $person->team,
            'duration'         => (int) ($input['duration_seconds'] ?? $input['duration'] ?? 0),
            'max_scroll'       => (int) ($input['max_scroll'] ?? 0),
            'referrer'         => (string) ($input['referrer'] ?? ''),
            'initial_referrer' => (string) ($input['initial_referrer'] ?? ''),
            'events'           => $input['events'] ?? [],
        ];

        if (!TrafficValidatorService::canSave($payload)) {
            return ['http_code' => 200, 'success' => false, 'reason' => 'missing_requirements'];
        }

        $uaInfo = TrafficValidatorService::parseDeviceInfo($userAgent);

        // 8. Lưu log chính và tối đa 150 hành vi
        $log = DB::transaction(function () use ($input, $person, $assignmentId, $ip, $userAgent, $uaInfo, $url, $pagePath, $payload) {
            $log = StaffTrafficLog::create([
                'session_id'       => Str::limit((string) ($input['session_id'] ?? Str::uuid()), 64, ''),
                'device_id'        => Str::limit((string) ($input['device_id'] ?? ''), 64, ''),
                'assignment_id'    => $assignmentId,
                'user_name'        => $person->user_name,
                'emp_code'         => $person->emp_code,
                'class_code'       => $person->class_code,
                'team'             => $person->team,
                'ip'               => $ip,
                'user_agent'       => (string) $userAgent,
                'device_type'      => $uaInfo['device_type'],
                'browser'          => $uaInfo['browser'],
                'url'              => $url,
                'page_path'        => $pagePath,
                'referrer'         => (string) ($input['referrer'] ?? ''),
                'initial_referrer' => (string) ($input['initial_referrer'] ?? ''),
                'duration'         => $payload['duration'],
                'max_scroll'       => $payload['max_scroll'],
                'is_valid'         => true,
                'invalid_reason'   => null,
            ]);

            $events = array_slice((array) ($input['events'] ?? []), 0, 150);
            $behaviorRows = [];
            foreach ($events as $ev) {
                if (!is_array($ev)) {
                    continue;
                }
                $behaviorRows[] = [
                    'traffic_log_id' => $log->id,
                    'emp_code'       => $person->emp_code,
                    'event_type'     => Str::limit((string) ($ev['type'] ?? 'event'), 50, ''),
                    'event_data'     => json_encode($ev['data'] ?? [], JSON_UNESCAPED_UNICODE),
                    'offset_seconds' => max(0, (int) ($ev['offset'] ?? 0)),
                    'event_time'     => StaffTrackingConfig::now(),
                ];
            }
            if (!empty($behaviorRows)) {
                StaffBehaviorLog::insert($behaviorRows);
            }

            return $log;
        });

        // Cập nhật record auto_completed nếu đạt target ngày (nhưng KHÔNG ghi đè manual_completed)
        if ($assignment) {
            $this->syncAutoDailyCompletion($assignment, $person, $today);
        }

        Cache::forget('st_admin_dashboard_kpi_v1');

        return ['http_code' => 201, 'success' => true, 'id' => $log->id];
    }

    private function syncAutoDailyCompletion(StaffAssignment $assignment, StaffPersonnel $person, string $dateStr): void
    {
        $existing = StaffDailyCompletion::where('assignment_id', $assignment->id)
            ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($person->emp_code, 'UTF-8')])
            ->where('date', $dateStr)
            ->first();

        if ($existing && $existing->status === 'manual_completed') {
            return;
        }

        $actual = (int) StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($person->emp_code, 'UTF-8')])
            ->where('created_at', '>=', $dateStr . ' 00:00:00')
            ->where('created_at', '<=', $dateStr . ' 23:59:59')
            ->where(function ($q) use ($assignment) {
                $q->where('assignment_id', $assignment->id)->orWhereNull('assignment_id');
            })
            ->distinct('page_path')
            ->count('page_path');

        $target = KpiCalculationService::resolveDailyLimit($assignment, $person->emp_code, $person);
        $status = ($actual >= $target && $target > 0) ? 'auto_completed' : 'pending';

        StaffDailyCompletion::updateOrCreate(
            [
                'assignment_id' => $assignment->id,
                'emp_code'      => $person->emp_code,
                'date'          => $dateStr,
            ],
            [
                'status'        => $status,
                'locked_target' => $target,
                'achieved'      => $actual,
            ]
        );
    }

    /**
     * FR-006: Dữ liệu Dashboard nhân sự trên popup frontend.
     */
    public function buildMemberDashboard(StaffPersonnel $person): array
    {
        $this->kpiService->autoExpireAssignments($this->payoutService);

        $today = StaffTrackingConfig::today();
        $empLower = mb_strtolower($person->emp_code, 'UTF-8');

        $todayVisitedPaths = StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->where('created_at', '>=', $today . ' 00:00:00')
            ->where('created_at', '<=', $today . ' 23:59:59')
            ->pluck('page_path')
            ->unique()
            ->values()
            ->all();

        $allAssignments = StaffAssignment::whereIn('status', ['active', 'ended'])
            ->orderByDesc('id')
            ->get();

        $activeMissions = [];
        $futureMissions = [];
        $completedMissions = [];

        // Thu thập tất cả path cần lấy thông tin sản phẩm (SKU, name)
        $allPathsForLookup = [];
        $candidateAssignments = [];

        foreach ($allAssignments as $assign) {
            if (!KpiCalculationService::personMatchesAssignment($person, $assign)) {
                continue;
            }
            [$sDate, $eDate] = KpiCalculationService::getPeriodDates(
                $assign->period_type,
                $assign->period_value,
                $assign->created_at?->toDateTimeString()
            );

            if ($assign->status === 'active' && $sDate > $today) {
                $futureMissions[] = [
                    'id'           => $assign->id,
                    'title'        => $assign->title,
                    'period_type'  => $assign->period_type,
                    'period_value' => $assign->period_value,
                    'start_date'   => $sDate,
                    'end_date'     => $eDate,
                    'kpi_target'   => (int) $assign->kpi_target,
                ];
                continue;
            }

            if ($assign->status === 'active' && $today >= $sDate && $today <= $eDate) {
                $stats = $this->kpiService->calcStaffDailyStats($assign, $person->emp_code, $person);
                $todayStat = $stats['days'][$today] ?? ['actual' => 0, 'credited' => 0, 'target' => $stats['daily_limit'], 'is_done' => false, 'is_manual' => false];

                $links = [];
                if (empty($todayStat['is_done']) && KpiCalculationService::isOffDay($assign, $today) === null) {
                    if (RoundRobinDispatcherService::isRandomMode($assign->product_selection)) {
                        $links = $this->roundRobin->getDailyPaths($assign, $today, $person->emp_code);
                    } elseif ($assign->product_selection !== 'all') {
                        foreach (preg_split('/[\r\n,]+/', (string) $assign->allowed_paths) as $ln) {
                            $ln = trim($ln);
                            if ($ln !== '') {
                                $links[] = StaffTrackingConfig::normalizePath($ln);
                            }
                        }
                        $links = array_values(array_diff($links, $todayVisitedPaths));
                    }
                }

                $pendingLinks = array_values(array_diff($links, $todayVisitedPaths));
                $allPathsForLookup = array_merge($allPathsForLookup, $pendingLinks);

                $candidateAssignments[] = [
                    'assign'        => $assign,
                    'start_date'    => $sDate,
                    'end_date'      => $eDate,
                    'stats'         => $stats,
                    'today_stat'    => $todayStat,
                    'pending_links' => $pendingLinks,
                ];
            }
        }

        // Batch lookup thông tin sản phẩm (SKU, name) cho các pending links
        $productMap = [];
        $slugs = [];
        foreach ($allPathsForLookup as $p) {
            if (preg_match('#^/product/([^/]+)/?$#', $p, $m)) {
                $slugs[] = $m[1];
            }
        }
        if (!empty($slugs)) {
            $prods = Product::whereIn('slug', array_values(array_unique($slugs)))
                ->get(['id', 'name', 'slug', 'sku']);
            foreach ($prods as $prod) {
                $productMap['/product/' . mb_strtolower($prod->slug, 'UTF-8') . '/'] = [
                    'name' => $prod->name,
                    'sku'  => $prod->sku ?: $prod->name,
                ];
            }
        }

        foreach ($candidateAssignments as $item) {
            $assign = $item['assign'];
            $pendingItems = array_map(function ($path) use ($productMap) {
                $info = $productMap[$path] ?? null;
                $keyword = $info ? ($info['sku'] ?: $info['name']) : trim($path, '/');
                return [
                    'path'    => $path,
                    'url'     => url($path),
                    'name'    => $info['name'] ?? $keyword,
                    'keyword' => $keyword,
                ];
            }, $item['pending_links']);

            $missionPayload = [
                'id'               => $assign->id,
                'title'            => $assign->title,
                'period_type'      => $assign->period_type,
                'period_value'     => $assign->period_value,
                'start_date'       => $item['start_date'],
                'end_date'         => $item['end_date'],
                'kpi_target'       => (int) $assign->kpi_target,
                'achieved'         => (int) $item['stats']['total_achieved'],
                'today_achieved'   => (int) $item['today_stat']['credited'],
                'daily_limit'      => (int) $item['today_stat']['target'],
                'today_is_done'    => !empty($item['today_stat']['is_done']),
                'today_is_manual'  => !empty($item['today_stat']['is_manual']),
                'off_reason'       => KpiCalculationService::isOffDay($assign, $today),
                'product_selection'=> $assign->product_selection,
                'pending_links'    => $pendingItems,
            ];

            if (!empty($item['today_stat']['is_done'])) {
                $completedMissions[] = $missionPayload;
            } else {
                $activeMissions[] = $missionPayload;
            }
        }

        // Tab Tiền: tách riêng Đã chuyển khoản (từng đợt) và Chờ thanh toán theo kỳ
        $payouts = StaffPayout::with('assignment:id,title')
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->orderByDesc('id')
            ->get();

        $paidTotal = 0.0;
        $unpaidTotal = 0.0;
        $paidList = [];
        $unpaidList = [];

        foreach ($payouts as $p) {
            $paidAmt = (float) $p->paid_amount;
            $remAmt  = max(0.0, (float) $p->amount - $paidAmt);
            if ($paidAmt > 0) {
                $paidTotal += $paidAmt;
                $paidList[] = [
                    'assignment_title' => $p->assignment?->title ?? "Nhiệm vụ #{$p->assignment_id}",
                    'period_value'     => $p->period_value,
                    'achieved'         => (int) $p->paid_achieved,
                    'payout_rate'      => (float) $p->payout_rate,
                    'paid_amount'      => $paidAmt,
                    'paid_at'          => $p->last_paid_at?->timezone(StaffTrackingConfig::TIMEZONE)->format('d/m/Y H:i') ?? '',
                ];
            }
            if ($remAmt > 0) {
                $unpaidTotal += $remAmt;
                $unpaidList[] = [
                    'assignment_title' => $p->assignment?->title ?? "Nhiệm vụ #{$p->assignment_id}",
                    'period_value'     => $p->period_value,
                    'achieved'         => (int) $p->kpi_achieved,
                    'payout_rate'      => (float) $p->payout_rate,
                    'pending_amount'   => $remAmt,
                ];
            }
        }

        return [
            'success'             => true,
            'user_name'           => $person->user_name,
            'emp_code'            => $person->emp_code,
            'class_code'          => $person->class_code,
            'team'                => $person->team,
            'active_missions'     => $activeMissions,
            'future_missions'     => $futureMissions,
            'completed_missions'  => $completedMissions,
            'today_visited_paths' => $todayVisitedPaths,
            'bank_account'        => [
                'bank_code'      => $person->bank_code,
                'account_number' => $person->account_number,
                'account_name'   => $person->account_name,
            ],
            'payout_summary'      => [
                'paid_total'   => $paidTotal,
                'unpaid_total' => $unpaidTotal,
                'paid_list'    => $paidList,
                'unpaid_list'  => $unpaidList,
            ],
        ];
    }

    public function getMemberHistory(StaffPersonnel $person, int $page = 1, int $perPage = 5): array
    {
        $today = StaffTrackingConfig::today();
        $query = StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($person->emp_code, 'UTF-8')])
            ->where('created_at', '>=', $today . ' 00:00:00')
            ->where('created_at', '<=', $today . ' 23:59:59')
            ->orderByDesc('id');

        $totalItems = (clone $query)->count();
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $page = max(1, min($page, $totalPages));

        $logs = $query->forPage($page, $perPage)->get(['id', 'page_path', 'url', 'duration', 'max_scroll', 'created_at']);

        return [
            'success'      => true,
            'logs'         => $logs->map(fn ($l) => [
                'id'         => $l->id,
                'page_path'  => $l->page_path,
                'url'        => $l->url,
                'duration'   => $l->duration,
                'max_scroll' => $l->max_scroll,
                'time'       => $l->created_at?->timezone(StaffTrackingConfig::TIMEZONE)->format('H:i:s'),
            ])->all(),
            'total_items'  => $totalItems,
            'total_pages'  => $totalPages,
            'current_page' => $page,
        ];
    }
}
