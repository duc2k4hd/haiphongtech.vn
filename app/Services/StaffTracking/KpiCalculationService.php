<?php

namespace App\Services\StaffTracking;

use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffAssignmentRuleSnapshot;
use App\Models\StaffTracking\StaffDailyCompletion;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffTrafficLog;
use App\Support\StaffTrackingConfig;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class KpiCalculationService
{
    public function __construct(
        private readonly RoundRobinDispatcherService $roundRobin
    ) {
    }

    /**
     * BR-001: Quy đổi (period_type, period_value, created_at) thành [start_date, end_date] định dạng Y-m-d.
     */
    public static function getPeriodDates(string $periodType, string $periodValue, ?string $createdAt = null): array
    {
        $tz = StaffTrackingConfig::TIMEZONE;
        $today = Carbon::now($tz)->format('Y-m-d');
        $val = trim($periodValue);

        switch ($periodType) {
            case 'day':
                if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $val, $m)) {
                    $d = "{$m[3]}-{$m[2]}-{$m[1]}";
                } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                    $d = $val;
                } else {
                    $d = $today;
                }
                return [$d, $d];

            case 'week':
                if (preg_match('/^(\d{4})-W(\d{2})$/i', $val, $m)) {
                    $dt = Carbon::now($tz)->setISODate((int) $m[1], (int) $m[2], 1);
                    return [$dt->format('Y-m-d'), $dt->copy()->addDays(6)->format('Y-m-d')];
                }
                $dt = Carbon::now($tz)->startOfWeek();
                return [$dt->format('Y-m-d'), $dt->copy()->endOfWeek()->format('Y-m-d')];

            case 'year':
                $year = preg_match('/^\d{4}$/', $val) ? $val : Carbon::now($tz)->format('Y');
                $end = "{$year}-12-31";
                $start = "{$year}-01-01";
                if ($createdAt) {
                    $cYear = Carbon::parse($createdAt, $tz)->format('Y');
                    if ($cYear === $year) {
                        $start = Carbon::parse($createdAt, $tz)->format('Y-m-d');
                    }
                } elseif ($year === Carbon::now($tz)->format('Y')) {
                    $start = $today;
                }
                return [$start, $end];

            case 'month':
            default:
                if (preg_match('/^(\d{4})-(\d{2})$/', $val, $m)) {
                    $dt = Carbon::createFromDate((int) $m[1], (int) $m[2], 1, $tz);
                } else {
                    $dt = Carbon::now($tz)->startOfMonth();
                }
                return [$dt->format('Y-m-d'), $dt->copy()->endOfMonth()->format('Y-m-d')];
        }
    }

    /**
     * Kiểm tra ngày có phải ngày nghỉ (Chủ nhật / Ngày lễ) theo cấu hình nhiệm vụ hay không.
     */
    public static function isOffDay(StaffAssignment $assignment, string $dateStr): ?string
    {
        $dt = Carbon::createFromFormat('Y-m-d', $dateStr, StaffTrackingConfig::TIMEZONE);
        if (!$assignment->allow_sunday && $dt->dayOfWeek === Carbon::SUNDAY) {
            return 'sunday_off';
        }
        if (!$assignment->allow_holiday) {
            $holidays = (array) $assignment->holidays;
            foreach ($holidays as $h) {
                $hDate = is_array($h) ? ($h['date'] ?? '') : (string) $h;
                if ($hDate === $dateStr) {
                    return 'holiday_off';
                }
            }
        }
        return null;
    }

    /**
     * Kiểm tra nhân sự có thuộc phạm vi nhiệm vụ hay không.
     */
    public static function personMatchesAssignment(StaffPersonnel $person, StaffAssignment $assignment): bool
    {
        if ($assignment->assign_scope === 'general') {
            return true;
        }
        $targets = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim($v), 'UTF-8'),
            explode(',', (string) $assignment->target_value)
        )));
        if (empty($targets)) {
            return false;
        }

        $val = match ($assignment->target_type) {
            'class_code' => mb_strtolower(trim((string) $person->class_code), 'UTF-8'),
            'emp_code'   => mb_strtolower(trim((string) $person->emp_code), 'UTF-8'),
            default      => mb_strtolower(trim((string) $person->team), 'UTF-8'),
        };

        return in_array($val, $targets, true);
    }

    /**
     * Xác định số lượng mã/ngày (daily_limit) hiệu lực của 1 nhân sự trong nhiệm vụ.
     */
    public static function resolveDailyLimit(StaffAssignment $assignment, string $empCode, ?StaffPersonnel $person = null): int
    {
        $empLower = mb_strtolower(trim($empCode), 'UTF-8');
        $staffLimits = (array) $assignment->staff_limits;
        foreach ($staffLimits as $k => $v) {
            if (mb_strtolower(trim((string) $k), 'UTF-8') === $empLower && (int) $v > 0) {
                return (int) $v;
            }
        }
        if ($person && !empty($person->custom_daily_limit) && (int) $person->custom_daily_limit > 0) {
            return (int) $person->custom_daily_limit;
        }
        return max(1, (int) ($assignment->daily_links_limit ?: 10));
    }

    /**
     * BR-005: Tính danh sách đường dẫn hợp lệ từ product_ids/category_ids/allowed_paths.
     */
    public function resolveAllowedPathsFromRule(string $selection, ?string $productIds, ?string $categoryIds, ?array $phasesData = null): array
    {
        if ($selection === 'all' || $selection === 'random_all' || $selection === 'random_distribution') {
            return [];
        }

        $paths = [];
        if ($selection === 'phases' && is_array($phasesData)) {
            foreach ($phasesData as $phase) {
                if (!is_array($phase)) {
                    continue;
                }
                $pSel = (string) ($phase['product_selection'] ?? 'all');
                if ($pSel === 'all') {
                    return [];
                }
                $paths = array_merge($paths, $this->resolveAllowedPathsFromRule(
                    $pSel,
                    (string) ($phase['product_ids'] ?? ''),
                    (string) ($phase['category_ids'] ?? ''),
                    null
                ));
            }
            return array_values(array_unique($paths));
        }

        $query = Product::where('status', 'active');
        if ($selection === 'custom' || $selection === 'random_custom') {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $productIds))));
            if (empty($ids)) {
                return [];
            }
            $query->whereIn('id', $ids);
        } elseif ($selection === 'category' || $selection === 'random_category') {
            $catIds = array_values(array_filter(array_map('intval', explode(',', (string) $categoryIds))));
            if (empty($catIds)) {
                return [];
            }
            $query->where(function ($q) use ($catIds) {
                $q->whereIn('category_id', $catIds)
                  ->orWhereExists(function ($sub) use ($catIds) {
                      $sub->selectRaw('1')
                          ->from('category_product')
                          ->whereColumn('category_product.product_id', 'products.id')
                          ->whereIn('category_product.category_id', $catIds);
                  });
            });
        }

        foreach ($query->pluck('slug') as $slug) {
            $clean = trim((string) $slug, '/');
            if ($clean !== '') {
                $paths[] = '/product/' . mb_strtolower($clean, 'UTF-8') . '/';
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * BR-005: Lấy tất cả đường dẫn lịch sử (hiện tại + tích lũy + snapshots + phases).
     */
    public function getAllHistoricalAllowedPaths(StaffAssignment $assignment): array
    {
        $paths = [];
        foreach ([$assignment->allowed_paths, $assignment->all_historical_paths] as $raw) {
            if (!empty($raw)) {
                foreach (preg_split('/[\r\n,]+/', (string) $raw) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $paths[] = StaffTrackingConfig::normalizePath($line);
                    }
                }
            }
        }

        foreach ($assignment->snapshots as $snap) {
            $payload = (array) $snap->rule_payload;
            if (!empty($payload['allowed_paths'])) {
                foreach (preg_split('/[\r\n,]+/', (string) $payload['allowed_paths']) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $paths[] = StaffTrackingConfig::normalizePath($line);
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Lưu snapshot quy tắc cũ khi admin cập nhật nhiệm vụ giữa chu kỳ (BR-005).
     */
    public function saveRuleSnapshotBeforeUpdate(StaffAssignment $assignment): void
    {
        $now = StaffTrackingConfig::now()->toDateTimeString();
        StaffAssignmentRuleSnapshot::create([
            'assignment_id'   => $assignment->id,
            'effective_until' => $now,
            'rule_payload'    => [
                'kpi_target'        => $assignment->kpi_target,
                'product_selection' => $assignment->product_selection,
                'product_ids'       => $assignment->product_ids,
                'category_ids'      => $assignment->category_ids,
                'allowed_paths'     => $assignment->allowed_paths,
                'phases_data'       => $assignment->phases_data,
            ],
        ]);

        // Gộp path cũ vào all_historical_paths
        $merged = $this->getAllHistoricalAllowedPaths($assignment);
        $assignment->all_historical_paths = implode("\n", $merged);
    }

    /**
     * Kiểm tra một URL/path có khớp nhiệm vụ cho nhân sự vào ngày chỉ định hay không.
     */
    public function isPathAllowedForStaffOnDate(StaffAssignment $assignment, string $pagePath, string $empCode, string $dateStr, bool $forLogValidation = false): bool
    {
        $normPath = StaffTrackingConfig::normalizePath($pagePath);
        $mode = (string) $assignment->product_selection;

        if ($mode === 'phases') {
            $phases = (array) $assignment->phases_data;
            foreach ($phases as $phase) {
                if (!is_array($phase)) {
                    continue;
                }
                $pStart = (string) ($phase['start_date'] ?? '');
                $pEnd   = (string) ($phase['end_date'] ?? '');
                if (($pStart === '' || $dateStr >= $pStart) && ($pEnd === '' || $dateStr <= $pEnd)) {
                    $pSel = (string) ($phase['product_selection'] ?? 'all');
                    if ($pSel === 'all') {
                        return true;
                    }
                    $phasePaths = $this->resolveAllowedPathsFromRule(
                        $pSel,
                        (string) ($phase['product_ids'] ?? ''),
                        (string) ($phase['category_ids'] ?? '')
                    );
                    if (in_array($normPath, $phasePaths, true)) {
                        return true;
                    }
                }
            }
            if ($forLogValidation) {
                $hist = $this->getAllHistoricalAllowedPaths($assignment);
                return in_array($normPath, $hist, true);
            }
            return false;
        }

        if (RoundRobinDispatcherService::isRandomMode($mode)) {
            $daily = $this->roundRobin->getDailyPaths($assignment, $dateStr, $empCode);
            if (in_array($normPath, $daily, true)) {
                return true;
            }
            if ($forLogValidation) {
                $hist = $this->getAllHistoricalAllowedPaths($assignment);
                return in_array($normPath, $hist, true);
            }
            return false;
        }

        if ($mode === 'all') {
            return true;
        }

        $allowed = [];
        foreach (preg_split('/[\r\n,]+/', (string) $assignment->allowed_paths) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $allowed[] = StaffTrackingConfig::normalizePath($line);
            }
        }
        if (in_array($normPath, $allowed, true)) {
            return true;
        }

        if ($forLogValidation) {
            $hist = $this->getAllHistoricalAllowedPaths($assignment);
            return in_array($normPath, $hist, true);
        }

        return false;
    }

    /**
     * Tính thống kê từng ngày của 1 nhân sự trong nhiệm vụ (bao gồm duyệt thủ công BR-006).
     */
    public function calcStaffDailyStats(StaffAssignment $assignment, string $empCode, ?StaffPersonnel $person = null): array
    {
        [$startDate, $endDate] = self::getPeriodDates(
            $assignment->period_type,
            $assignment->period_value,
            $assignment->created_at?->toDateTimeString()
        );
        $today = StaffTrackingConfig::today();
        $empLower = mb_strtolower(trim($empCode), 'UTF-8');

        // Batch query đếm số log hợp lệ theo ngày (0 N+1)
        $logsByDate = StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->where('created_at', '>=', $startDate . ' 00:00:00')
            ->where('created_at', '<=', $endDate . ' 23:59:59')
            ->where(function ($q) use ($assignment) {
                $q->where('assignment_id', $assignment->id)
                  ->orWhereNull('assignment_id');
            })
            ->selectRaw('DATE(created_at) as log_date, COUNT(DISTINCT page_path) as cnt')
            ->groupBy('log_date')
            ->pluck('cnt', 'log_date')
            ->toArray();

        $completions = StaffDailyCompletion::where('assignment_id', $assignment->id)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->whereBetween('date', [$startDate, $endDate])
            ->get()
            ->keyBy(fn ($c) => $c->date->format('Y-m-d'));

        $dailyLimit = self::resolveDailyLimit($assignment, $empCode, $person);

        $days = [];
        $totalActual = 0;
        $totalCredited = 0;
        $manualBonus = 0;

        $cursor = Carbon::createFromFormat('Y-m-d', $startDate, StaffTrackingConfig::TIMEZONE);
        $endDt  = Carbon::createFromFormat('Y-m-d', $endDate, StaffTrackingConfig::TIMEZONE);

        while ($cursor->lte($endDt)) {
            $d = $cursor->format('Y-m-d');
            $actual = (int) ($logsByDate[$d] ?? 0);
            $comp = $completions->get($d);

            $offReason = self::isOffDay($assignment, $d);
            $target = ($comp && $comp->locked_target > 0 && $d < $today)
                ? (int) $comp->locked_target
                : $dailyLimit;

            $isManual = $comp && $comp->status === 'manual_completed';
            if ($isManual) {
                $credited = max((int) $comp->locked_target, (int) $comp->achieved, $actual, $target);
                $bonus = max(0, $credited - $actual);
                $status = 'manual_completed';
            } elseif ($d > $today) {
                $credited = 0;
                $bonus = 0;
                $status = 'future';
            } elseif ($offReason !== null && $actual === 0) {
                $credited = 0;
                $bonus = 0;
                $status = $offReason;
            } elseif ($actual >= $target && $target > 0) {
                $credited = $actual;
                $bonus = 0;
                $status = 'auto_completed';
            } else {
                $credited = $actual;
                $bonus = 0;
                $status = 'pending';
            }

            $totalActual += $actual;
            $totalCredited += $credited;
            $manualBonus += $bonus;

            $days[$d] = [
                'date'      => $d,
                'actual'    => $actual,
                'credited'  => $credited,
                'bonus'     => $bonus,
                'target'    => $target,
                'status'    => $status,
                'is_manual' => $isManual,
                'is_done'   => $isManual || ($actual >= $target && $target > 0),
                'created_by'=> $comp?->created_by ?? '',
            ];

            $cursor->addDay();
        }

        return [
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'daily_limit'    => $dailyLimit,
            'total_actual'   => $totalActual,
            'total_achieved' => $totalCredited,
            'manual_bonus'   => $manualBonus,
            'days'           => $days,
        ];
    }

    /**
     * BR-006: Bật/tắt duyệt hoàn thành thủ công theo ngày.
     */
    public function toggleManualDailyCompletion(StaffAssignment $assignment, string $empCode, string $dateStr, string $adminName): array
    {
        $empLower = mb_strtolower(trim($empCode), 'UTF-8');
        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [$empLower])->first();
        $effectiveTarget = self::resolveDailyLimit($assignment, $empCode, $person);

        $actualLogs = (int) StaffTrafficLog::where('is_valid', true)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->where('created_at', '>=', $dateStr . ' 00:00:00')
            ->where('created_at', '<=', $dateStr . ' 23:59:59')
            ->where(function ($q) use ($assignment) {
                $q->where('assignment_id', $assignment->id)->orWhereNull('assignment_id');
            })
            ->distinct('page_path')
            ->count('page_path');

        $record = StaffDailyCompletion::where('assignment_id', $assignment->id)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->where('date', $dateStr)
            ->first();

        if ($record && $record->status === 'manual_completed') {
            $locked = (int) $record->locked_target;
            $newStatus = ($locked > 0 && $actualLogs >= $locked) ? 'auto_completed' : 'pending';
            $record->update([
                'status'     => $newStatus,
                'achieved'   => $actualLogs,
                'created_by' => '',
            ]);
            $action = 'unapproved';
        } else {
            $prevTarget = ($record && $record->locked_target > 0) ? (int) $record->locked_target : $effectiveTarget;
            $finalAchieved = max((int) ($record?->achieved ?? 0), $actualLogs, $prevTarget);
            $record = StaffDailyCompletion::updateOrCreate(
                [
                    'assignment_id' => $assignment->id,
                    'emp_code'      => $person ? $person->emp_code : $empCode,
                    'date'          => $dateStr,
                ],
                [
                    'status'        => 'manual_completed',
                    'locked_target' => $prevTarget,
                    'achieved'      => $finalAchieved,
                    'created_by'    => $adminName,
                ]
            );
            $action = 'approved';
        }

        StaffTrackingConfig::bumpAssignVersion();

        return [
            'action' => $action,
            'record' => $record,
        ];
    }

    /**
     * FR-014: Tự động đóng các nhiệm vụ đã quá hạn end_date (chạy tối đa 5 phút/lần).
     */
    public function autoExpireAssignments(?PayoutAndWalletService $payoutService = null): int
    {
        if (!Cache::add('st_auto_expire_guard', 1, 300)) {
            return 0;
        }

        $today = StaffTrackingConfig::today();
        $expiredCount = 0;

        $candidates = StaffAssignment::whereIn('status', ['active', 'paused'])->get();
        foreach ($candidates as $assign) {
            [, $endDate] = self::getPeriodDates(
                $assign->period_type,
                $assign->period_value,
                $assign->created_at?->toDateTimeString()
            );
            if ($today > $endDate) {
                $assign->status = 'ended';
                $assign->save();
                $expiredCount++;
                if ($payoutService) {
                    $payoutService->calculateSingleAssignmentPayout($assign);
                }
            }
        }

        if ($expiredCount > 0) {
            StaffTrackingConfig::bumpAssignVersion();
        }

        return $expiredCount;
    }

    /**
     * BR-011: Tạo dữ liệu báo cáo tuần cho 1 nhiệm vụ (hỗ trợ cross-month).
     */
    public function buildWeeklyReportData(StaffAssignment $assignment, int $targetDaysPerWeek = 2): array
    {
        [$startDate, $endDate] = self::getPeriodDates(
            $assignment->period_type,
            $assignment->period_value,
            $assignment->created_at?->toDateTimeString()
        );

        $tz = StaffTrackingConfig::TIMEZONE;
        $firstMonday = Carbon::createFromFormat('Y-m-d', $startDate, $tz)->startOfWeek(Carbon::MONDAY);
        $lastSunday  = Carbon::createFromFormat('Y-m-d', $endDate, $tz)->endOfWeek(Carbon::SUNDAY);

        $weeks = [];
        $wCursor = $firstMonday->copy();
        $wIdx = 1;
        while ($wCursor->lte($lastSunday)) {
            $wEnd = $wCursor->copy()->addDays(6);
            $weeks[] = [
                'index'      => $wIdx++,
                'label'      => 'Tuần ' . ($wIdx - 1) . ' (' . $wCursor->format('d/m') . ' - ' . $wEnd->format('d/m') . ')',
                'start_date' => $wCursor->format('Y-m-d'),
                'end_date'   => $wEnd->format('Y-m-d'),
            ];
            $wCursor->addWeek();
        }

        $workers = $this->getMatchingPersonnel($assignment);
        $rows = [];
        foreach ($workers as $person) {
            $stats = $this->calcStaffDailyStats($assignment, $person->emp_code, $person);
            $weekSummaries = [];
            $passedWeeks = 0;

            foreach ($weeks as $wk) {
                $completedDays = 0;
                $weekTraffic = 0;
                $dCursor = Carbon::createFromFormat('Y-m-d', $wk['start_date'], $tz);
                $dEnd = Carbon::createFromFormat('Y-m-d', $wk['end_date'], $tz);
                while ($dCursor->lte($dEnd)) {
                    $ds = $dCursor->format('Y-m-d');
                    if (isset($stats['days'][$ds])) {
                        $dayInfo = $stats['days'][$ds];
                        $weekTraffic += (int) $dayInfo['credited'];
                        if (!empty($dayInfo['is_done'])) {
                            $completedDays++;
                        }
                    }
                    $dCursor->addDay();
                }
                $passed = $completedDays >= $targetDaysPerWeek;
                if ($passed) {
                    $passedWeeks++;
                }
                $weekSummaries[] = [
                    'completed_days' => $completedDays,
                    'traffic'        => $weekTraffic,
                    'passed'         => $passed,
                ];
            }

            $rows[] = [
                'emp_code'       => $person->emp_code,
                'user_name'      => $person->user_name,
                'class_code'     => $person->class_code,
                'team'           => $person->team,
                'phone'          => $person->phone,
                'daily_limit'    => $stats['daily_limit'],
                'total_actual'   => $stats['total_actual'],
                'total_achieved' => $stats['total_achieved'],
                'manual_bonus'   => $stats['manual_bonus'],
                'passed_weeks'   => $passedWeeks,
                'weeks'          => $weekSummaries,
                'days'           => $stats['days'],
            ];
        }

        return [
            'assignment' => $assignment,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'weeks'      => $weeks,
            'rows'       => $rows,
        ];
    }

    /**
     * Lấy tất cả nhân sự thuộc phạm vi của nhiệm vụ.
     */
    public function getMatchingPersonnel(StaffAssignment $assignment)
    {
        $query = StaffPersonnel::query()->orderBy('emp_code', 'asc');
        if ($assignment->assign_scope === 'specific') {
            $targets = array_values(array_filter(array_map(
                fn ($v) => mb_strtolower(trim($v), 'UTF-8'),
                explode(',', (string) $assignment->target_value)
            )));
            if (empty($targets)) {
                return collect();
            }
            $col = match ($assignment->target_type) {
                'class_code' => 'class_code',
                'emp_code'   => 'emp_code',
                default      => 'team',
            };
            $query->whereIn(DB::raw("LOWER({$col})"), $targets);
        }

        return $query->get();
    }
}
