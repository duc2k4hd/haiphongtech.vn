<?php

namespace App\Services\StaffTracking;

use App\Models\Product;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffRoundRobinAllocation;
use App\Models\StaffTracking\StaffRoundRobinState;
use App\Support\StaffTrackingConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RoundRobinDispatcherService
{
    public const RANDOM_MODES = [
        'random_all',
        'random_category',
        'random_custom',
        'random_distribution',
    ];

    public static function isRandomMode(string $mode): bool
    {
        return in_array($mode, self::RANDOM_MODES, true);
    }

    /**
     * Lấy danh sách đường dẫn sản phẩm được cấp phát cho nhân sự trong ngày.
     */
    public function getDailyPaths(StaffAssignment $assignment, string $dateStr, string $empCode): array
    {
        if (!self::isRandomMode((string) $assignment->product_selection)) {
            return [];
        }

        $empLower = mb_strtolower(trim($empCode), 'UTF-8');
        if ($empLower === '') {
            return [];
        }

        $today = StaffTrackingConfig::today();
        if ($dateStr < $today) {
            $existing = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
                ->where('date', $dateStr)
                ->whereRaw('LOWER(emp_code) = ?', [$empLower])
                ->first();
            return $existing ? (array) $existing->allocated_paths : [];
        }

        $this->ensureDailyDispatch($assignment, $dateStr, $empLower);

        $row = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
            ->where('date', $dateStr)
            ->whereRaw('LOWER(emp_code) = ?', [$empLower])
            ->first();

        return $row ? array_values(array_filter((array) $row->allocated_paths)) : [];
    }

    /**
     * Đảm bảo ngày hôm nay đã được chia link cho toàn bộ nhân sự và tự phục hồi nếu trùng/thiếu.
     */
    public function ensureDailyDispatch(StaffAssignment $assignment, string $dateStr, ?string $requestingEmpCode = null): void
    {
        if ($dateStr < StaffTrackingConfig::today()) {
            return;
        }

        $existing = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
            ->where('date', $dateStr)
            ->get();

        if ($existing->isEmpty()) {
            $this->executeCyclicDispatch($assignment, $dateStr);
            return;
        }

        // Tự phục hồi nếu phát hiện >= 2 nhân sự nhận cùng tập path giống hệt nhau (trừ khi kho nhỏ hơn limit)
        $sourcePaths = $this->getSourcePathsForAssignment($assignment);
        $sourceCount = count($sourcePaths);

        if ($sourceCount > 0 && $existing->count() >= 2) {
            $hashes = [];
            $hasDuplicate = false;
            foreach ($existing as $alloc) {
                $paths = array_values(array_filter((array) $alloc->allocated_paths));
                if (empty($paths) || count($paths) >= $sourceCount) {
                    continue;
                }
                sort($paths);
                $sig = md5(implode('|', $paths));
                if (isset($hashes[$sig])) {
                    $hasDuplicate = true;
                    break;
                }
                $hashes[$sig] = true;
            }

            if ($hasDuplicate) {
                StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
                    ->where('date', $dateStr)
                    ->delete();
                $this->executeCyclicDispatch($assignment, $dateStr);
                return;
            }
        }

        // Nếu có nhân sự mới tham gia trong ngày chưa có bản ghi -> cấp phát bổ sung
        if ($requestingEmpCode) {
            $empLower = mb_strtolower(trim($requestingEmpCode), 'UTF-8');
            $hasForEmp = $existing->contains(fn ($r) => mb_strtolower((string) $r->emp_code, 'UTF-8') === $empLower);
            if (!$hasForEmp) {
                $this->dispatchAdditionalWorker($assignment, $dateStr, $empLower);
            }
        }
    }

    /**
     * Thuật toán Cyclic Round-Robin có Lock + Transaction.
     */
    public function executeCyclicDispatch(StaffAssignment $assignment, string $dateStr): bool
    {
        if ($dateStr < StaffTrackingConfig::today()) {
            return false;
        }

        $sourcePaths = $this->getSourcePathsForAssignment($assignment);
        $workers     = $this->getWorkersForAssignment($assignment);
        $n           = count($sourcePaths);

        if ($n === 0 || empty($workers)) {
            return false;
        }

        $lock = Cache::lock("st_rr_lock_{$assignment->id}", 5);
        if (!$lock->get()) {
            return false;
        }

        try {
            return DB::transaction(function () use ($assignment, $dateStr, $sourcePaths, $workers, $n) {
                // Kiểm tra lại trong transaction tránh double-dispatch
                $already = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
                    ->where('date', $dateStr)
                    ->exists();
                if ($already) {
                    return true;
                }

                $state = StaffRoundRobinState::where('assignment_id', $assignment->id)
                    ->lockForUpdate()
                    ->first();

                if (!$state) {
                    $state = StaffRoundRobinState::create([
                        'assignment_id'  => $assignment->id,
                        'current_cursor' => 0,
                        'last_item_id'   => null,
                        'cycle_count'    => 0,
                        'round_number'   => 0,
                        'version'        => 1,
                    ]);
                }

                $cursor = (int) $state->current_cursor % $n;
                if (!empty($state->last_item_id)) {
                    $idx = array_search($state->last_item_id, $sourcePaths, true);
                    if ($idx !== false) {
                        $cursor = ($idx + 1) % $n;
                    }
                }

                $totalAllocated = 0;
                $lastItem = $state->last_item_id;

                foreach ($workers as $worker) {
                    $limit = max(1, (int) $worker['limit']);
                    $allocated = [];
                    $steps = min($limit, $n);
                    for ($i = 0; $i < $steps; $i++) {
                        $item = $sourcePaths[$cursor % $n];
                        $allocated[] = $item;
                        $lastItem = $item;
                        $cursor = ($cursor + 1) % $n;
                        $totalAllocated++;
                    }
                    $allocated = array_values(array_unique($allocated));

                    StaffRoundRobinAllocation::create([
                        'assignment_id'   => $assignment->id,
                        'date'            => $dateStr,
                        'emp_code'        => $worker['emp_code'],
                        'allocated_paths' => $allocated,
                    ]);
                }

                $state->current_cursor = $cursor % $n;
                $state->last_item_id   = $lastItem;
                $state->cycle_count    = (int) $state->cycle_count + (int) floor($totalAllocated / $n);
                $state->round_number   = (int) $state->round_number + 1;
                $state->version        = (int) $state->version + 1;
                $state->save();

                return true;
            });
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Cấp phát bổ sung cho nhân sự mới xuất hiện trong ngày.
     */
    public function dispatchAdditionalWorker(StaffAssignment $assignment, string $dateStr, string $empCode): void
    {
        if ($dateStr < StaffTrackingConfig::today()) {
            return;
        }

        $workers = $this->getWorkersForAssignment($assignment);
        $targetWorker = null;
        foreach ($workers as $w) {
            if (mb_strtolower($w['emp_code'], 'UTF-8') === mb_strtolower($empCode, 'UTF-8')) {
                $targetWorker = $w;
                break;
            }
        }
        if (!$targetWorker) {
            return;
        }

        $sourcePaths = $this->getSourcePathsForAssignment($assignment);
        $n = count($sourcePaths);
        if ($n === 0) {
            return;
        }

        $lock = Cache::lock("st_rr_lock_{$assignment->id}", 5);
        if (!$lock->get()) {
            return;
        }

        try {
            DB::transaction(function () use ($assignment, $dateStr, $targetWorker, $sourcePaths, $n) {
                $exists = StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
                    ->where('date', $dateStr)
                    ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($targetWorker['emp_code'], 'UTF-8')])
                    ->exists();
                if ($exists) {
                    return;
                }

                $state = StaffRoundRobinState::where('assignment_id', $assignment->id)
                    ->lockForUpdate()
                    ->first();

                if (!$state) {
                    $state = StaffRoundRobinState::create([
                        'assignment_id'  => $assignment->id,
                        'current_cursor' => 0,
                        'last_item_id'   => null,
                        'cycle_count'    => 0,
                        'round_number'   => 0,
                        'version'        => 1,
                    ]);
                }

                $cursor = (int) $state->current_cursor % $n;
                if (!empty($state->last_item_id)) {
                    $idx = array_search($state->last_item_id, $sourcePaths, true);
                    if ($idx !== false) {
                        $cursor = ($idx + 1) % $n;
                    }
                }

                $limit = max(1, (int) $targetWorker['limit']);
                $steps = min($limit, $n);
                $allocated = [];
                $lastItem = $state->last_item_id;
                for ($i = 0; $i < $steps; $i++) {
                    $item = $sourcePaths[$cursor % $n];
                    $allocated[] = $item;
                    $lastItem = $item;
                    $cursor = ($cursor + 1) % $n;
                }

                StaffRoundRobinAllocation::create([
                    'assignment_id'   => $assignment->id,
                    'date'            => $dateStr,
                    'emp_code'        => $targetWorker['emp_code'],
                    'allocated_paths' => array_values(array_unique($allocated)),
                ]);

                $state->current_cursor = $cursor % $n;
                $state->last_item_id   = $lastItem;
                $state->version        = (int) $state->version + 1;
                $state->save();
            });
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Lấy danh sách path nguồn theo chế độ sản phẩm của nhiệm vụ (sort ORDER BY id ASC, unique).
     */
    public function getSourcePathsForAssignment(StaffAssignment $assignment): array
    {
        $mode = (string) $assignment->product_selection;
        $query = Product::where('status', 'active')->orderBy('id', 'asc');

        if ($mode === 'random_custom' || $mode === 'custom') {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $assignment->product_ids))));
            if (empty($ids)) {
                return [];
            }
            $query->whereIn('id', $ids);
        } elseif ($mode === 'random_category' || $mode === 'category') {
            $catIds = array_values(array_filter(array_map('intval', explode(',', (string) $assignment->category_ids))));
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

        $slugs = $query->pluck('slug')->all();
        $paths = [];
        foreach ($slugs as $slug) {
            $clean = trim((string) $slug, '/');
            if ($clean !== '') {
                $paths[] = '/product/' . mb_strtolower($clean, 'UTF-8') . '/';
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Lấy danh sách nhân sự khớp nhiệm vụ (sort theo emp_code) kèm daily limit từng người.
     */
    public function getWorkersForAssignment(StaffAssignment $assignment): array
    {
        $query = StaffPersonnel::query()->orderBy('emp_code', 'asc');

        if ($assignment->assign_scope === 'specific') {
            $targets = array_values(array_filter(array_map('trim', explode(',', (string) $assignment->target_value))));
            if (empty($targets)) {
                return [];
            }
            $lowerTargets = array_map(fn ($v) => mb_strtolower($v, 'UTF-8'), $targets);
            $col = match ($assignment->target_type) {
                'class_code' => 'class_code',
                'emp_code'   => 'emp_code',
                default      => 'team',
            };
            $query->whereIn(DB::raw("LOWER({$col})"), $lowerTargets);
        }

        $staffLimits = [];
        foreach ((array) $assignment->staff_limits as $k => $v) {
            $staffLimits[mb_strtolower(trim((string) $k), 'UTF-8')] = (int) $v;
        }
        $defaultLimit = max(1, (int) ($assignment->daily_links_limit ?: 10));

        $workers = [];
        $seen = [];
        foreach ($query->get(['emp_code', 'custom_daily_limit']) as $person) {
            $empKey = mb_strtolower(trim((string) $person->emp_code), 'UTF-8');
            if ($empKey === '' || isset($seen[$empKey])) {
                continue;
            }
            $seen[$empKey] = true;

            $limit = $defaultLimit;
            if (isset($staffLimits[$empKey]) && $staffLimits[$empKey] > 0) {
                $limit = $staffLimits[$empKey];
            } elseif (!empty($person->custom_daily_limit) && (int) $person->custom_daily_limit > 0) {
                $limit = (int) $person->custom_daily_limit;
            }

            $workers[] = [
                'emp_code' => $person->emp_code,
                'limit'    => $limit,
            ];
        }

        return $workers;
    }

    public function resetRoundRobin(StaffAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment) {
            StaffRoundRobinAllocation::where('assignment_id', $assignment->id)
                ->where('date', '>=', StaffTrackingConfig::today())
                ->delete();

            StaffRoundRobinState::updateOrCreate(
                ['assignment_id' => $assignment->id],
                [
                    'current_cursor' => 0,
                    'last_item_id'   => null,
                    'cycle_count'    => 0,
                    'round_number'   => 0,
                    'version'        => 1,
                ]
            );
        });
    }
}
