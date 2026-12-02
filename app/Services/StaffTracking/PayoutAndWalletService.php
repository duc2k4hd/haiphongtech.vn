<?php

namespace App\Services\StaffTracking;

use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffWallet;
use App\Models\StaffTracking\StaffWalletTransaction;
use App\Support\StaffTrackingConfig;
use Illuminate\Support\Facades\DB;

class PayoutAndWalletService
{
    public function __construct(
        private readonly KpiCalculationService $kpiService
    ) {
    }

    /**
     * BR-007: Xác định đơn giá thưởng theo đúng 6 tầng ưu tiên từ cao xuống thấp.
     */
    public function resolveEffectivePayoutRate(
        StaffAssignment $assignment,
        StaffPersonnel $person,
        ?StaffPayout $existingPayout = null
    ): float {
        $empLower = mb_strtolower(trim((string) $person->emp_code), 'UTF-8');

        // Tầng 1: assign.staff_rates[emp_code_lower] (cho phép 0đ)
        $staffRates = (array) $assignment->staff_rates;
        foreach ($staffRates as $k => $v) {
            if (mb_strtolower(trim((string) $k), 'UTF-8') === $empLower && $v !== null && $v !== '' && is_numeric($v) && (float) $v >= 0) {
                return (float) $v;
            }
        }

        // Tầng 2: st_personnel.custom_rate của chính emp_code
        if ($person->custom_rate !== null && (float) $person->custom_rate >= 0) {
            return (float) $person->custom_rate;
        }

        // Tầng 3: st_personnel.custom_rate tra theo cùng phone
        $phone = trim((string) $person->phone);
        if ($phone !== '') {
            $phoneRate = StaffPersonnel::where('phone', $phone)
                ->whereNotNull('custom_rate')
                ->where('custom_rate', '>=', 0)
                ->value('custom_rate');
            if ($phoneRate !== null) {
                return (float) $phoneRate;
            }
        }

        // Tầng 4: existing_payout.payout_rate đã lưu trước đó
        if ($existingPayout && $existingPayout->payout_rate !== null && (float) $existingPayout->payout_rate >= 0) {
            return (float) $existingPayout->payout_rate;
        }

        // Tầng 5: assign.payout_rate (> 0)
        if ($assignment->payout_rate !== null && (float) $assignment->payout_rate > 0) {
            return (float) $assignment->payout_rate;
        }

        // Tầng 6: Cấu hình chung st_payout_per_kpi
        return max(0.0, StaffTrackingConfig::getFloat('st_payout_per_kpi', 0));
    }

    /**
     * Tính toán payout cho toàn bộ nhân sự của 1 nhiệm vụ và đồng bộ ví nếu có chênh lệch.
     */
    public function calculateSingleAssignmentPayout(StaffAssignment $assignment): array
    {
        $workers = $this->kpiService->getMatchingPersonnel($assignment);
        $updated = [];

        foreach ($workers as $person) {
            $stats = $this->kpiService->calcStaffDailyStats($assignment, $person->emp_code, $person);
            $achieved = (int) $stats['total_achieved'];

            $existing = StaffPayout::where('assignment_id', $assignment->id)
                ->whereRaw('LOWER(emp_code) = ?', [mb_strtolower($person->emp_code, 'UTF-8')])
                ->where('period_value', $assignment->period_value)
                ->first();

            // Xóa bản ghi unpaid có achieved = 0
            if ($achieved <= 0) {
                if ($existing && $existing->status === 'unpaid' && (float) $existing->paid_amount <= 0) {
                    $existing->delete();
                }
                continue;
            }

            $rate = $this->resolveEffectivePayoutRate($assignment, $person, $existing);
            $amount = round($achieved * $rate, 2);
            $alreadyPaid = $existing ? (float) $existing->paid_amount : 0.0;
            $newStatus = ($amount > $alreadyPaid) ? 'unpaid' : 'paid';

            $payout = StaffPayout::updateOrCreate(
                [
                    'emp_code'      => $person->emp_code,
                    'assignment_id' => $assignment->id,
                    'period_value'  => $assignment->period_value,
                ],
                [
                    'user_name'    => $person->user_name,
                    'phone'        => (string) $person->phone,
                    'period_type'  => $assignment->period_type,
                    'kpi_target'   => (int) $assignment->kpi_target,
                    'kpi_achieved' => $achieved,
                    'payout_rate'  => $rate,
                    'amount'       => $amount,
                    'status'       => $newStatus,
                ]
            );

            $this->syncPayoutToWallet($payout);
            $updated[] = $payout;
        }

        return $updated;
    }

    /**
     * Cron hàng ngày 00:05: kết chuyển payout cho các nhiệm vụ kết thúc vào ngày $dateStr.
     */
    public function createPayoutRecordsForDate(string $dateStr): int
    {
        $count = 0;
        $assignments = StaffAssignment::whereIn('status', ['active', 'paused', 'ended'])->get();
        foreach ($assignments as $assign) {
            [, $endDate] = KpiCalculationService::getPeriodDates(
                $assign->period_type,
                $assign->period_value,
                $assign->created_at?->toDateTimeString()
            );
            if ($endDate <= $dateStr) {
                if ($assign->status !== 'ended') {
                    $assign->status = 'ended';
                    $assign->save();
                }
                $res = $this->calculateSingleAssignmentPayout($assign);
                $count += count($res);
            }
        }
        return $count;
    }

    /**
     * Tạo/lấy ví nội bộ cho nhân sự (có khóa dòng khi nằm trong transaction).
     */
    public function getOrCreateWallet(string $empCode, bool $lockForUpdate = false): StaffWallet
    {
        $empCode = trim($empCode);
        $query = StaffWallet::where('emp_code', $empCode);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $wallet = $query->first();
        if ($wallet) {
            return $wallet;
        }

        return StaffWallet::create([
            'emp_code'          => $empCode,
            'available_balance' => 0,
            'held_balance'      => 0,
            'version'           => 1,
        ]);
    }

    /**
     * BR-008: Đồng bộ tiền payout vào ví nội bộ (chống cộng/trừ trùng với khóa dòng & idempotency).
     */
    public function syncPayoutToWallet(StaffPayout $payout): void
    {
        $targetWalletAmt = 0.0;
        if ($payout->status === 'paid' || (float) $payout->paid_amount > 0) {
            $targetWalletAmt = (float) $payout->paid_amount > 0
                ? (float) $payout->paid_amount
                : (float) $payout->amount;
        }

        DB::transaction(function () use ($payout, $targetWalletAmt) {
            $wallet = $this->getOrCreateWallet($payout->emp_code, true);

            $txQuery = StaffWalletTransaction::where('emp_code', $payout->emp_code)
                ->whereIn('transaction_type', ['task_reward', 'manual_adjustment'])
                ->where('reference_type', 'payout')
                ->where(function ($q) use ($payout) {
                    $q->where('reference_id', (string) $payout->id)
                      ->orWhere('reference_id', 'like', $payout->id . '_%');
                });

            $rewarded = (float) $txQuery->sum('amount');
            $diff = round($targetWalletAmt - $rewarded, 2);

            if (abs($diff) < 0.01) {
                return;
            }

            $txCount = StaffWalletTransaction::where('emp_code', $payout->emp_code)
                ->where('reference_type', 'payout')
                ->where(function ($q) use ($payout) {
                    $q->where('reference_id', (string) $payout->id)
                      ->orWhere('reference_id', 'like', $payout->id . '_%');
                })
                ->count();

            $refId = $txCount === 0 ? (string) $payout->id : ($payout->id . '_' . ($txCount + 1));

            if ($diff > 0) {
                $wallet->available_balance = round((float) $wallet->available_balance + $diff, 2);
                $wallet->version = (int) $wallet->version + 1;
                $wallet->save();

                StaffWalletTransaction::create([
                    'wallet_id'               => $wallet->id,
                    'emp_code'                => $payout->emp_code,
                    'transaction_type'        => 'task_reward',
                    'amount'                  => $diff,
                    'available_balance_after' => $wallet->available_balance,
                    'held_balance_after'      => $wallet->held_balance,
                    'reference_type'          => 'payout',
                    'reference_id'            => $refId,
                    'description'             => "Thưởng nhiệm vụ #{$payout->assignment_id} ({$payout->period_value})",
                ]);
            } else {
                $deduct = abs($diff);
                $wallet->available_balance = round((float) $wallet->available_balance - $deduct, 2);
                $wallet->version = (int) $wallet->version + 1;
                $wallet->save();

                StaffWalletTransaction::create([
                    'wallet_id'               => $wallet->id,
                    'emp_code'                => $payout->emp_code,
                    'transaction_type'        => 'manual_adjustment',
                    'amount'                  => -$deduct,
                    'available_balance_after' => $wallet->available_balance,
                    'held_balance_after'      => $wallet->held_balance,
                    'reference_type'          => 'payout',
                    'reference_id'            => $refId,
                    'description'             => "Điều chỉnh chênh lệch nhiệm vụ #{$payout->assignment_id}",
                ]);
            }
        });
    }

    /**
     * Đánh dấu 1 bản ghi payout đã thanh toán đủ (thủ công hoặc webhook).
     */
    public function markPayoutPaid(StaffPayout $payout, ?string $transactionId = null): StaffPayout
    {
        return DB::transaction(function () use ($payout, $transactionId) {
            $locked = StaffPayout::where('id', $payout->id)->lockForUpdate()->firstOrFail();

            if ($transactionId && $locked->sepay_transaction_id === $transactionId && $locked->status === 'paid') {
                return $locked;
            }

            $now = StaffTrackingConfig::now();
            $locked->paid_amount   = $locked->amount;
            $locked->paid_achieved = $locked->kpi_achieved;
            $locked->status        = 'paid';
            $locked->paid_at       = $locked->paid_at ?: $now;
            $locked->last_paid_at  = $now;
            if ($transactionId) {
                $locked->sepay_transaction_id = $transactionId;
            }
            $locked->qr_code       = null;
            $locked->qr_expires_at = null;
            $locked->save();

            $this->syncPayoutToWallet($locked);

            return $locked;
        });
    }

    /**
     * Đóng băng tiền khi tạo yêu cầu rút tiền.
     */
    public function freezeFunds(string $empCode, float $amount, string $refId, string $description = ''): void
    {
        DB::transaction(function () use ($empCode, $amount, $refId, $description) {
            $wallet = $this->getOrCreateWallet($empCode, true);
            if ((float) $wallet->available_balance < $amount) {
                throw new \RuntimeException('Số dư khả dụng không đủ để thực hiện rút tiền.');
            }
            $wallet->available_balance = round((float) $wallet->available_balance - $amount, 2);
            $wallet->held_balance      = round((float) $wallet->held_balance + $amount, 2);
            $wallet->version           = (int) $wallet->version + 1;
            $wallet->save();

            StaffWalletTransaction::create([
                'wallet_id'               => $wallet->id,
                'emp_code'                => $empCode,
                'transaction_type'        => 'withdrawal_hold',
                'amount'                  => -$amount,
                'available_balance_after' => $wallet->available_balance,
                'held_balance_after'      => $wallet->held_balance,
                'reference_type'          => 'withdrawal',
                'reference_id'            => $refId,
                'description'             => $description ?: "Đóng băng rút tiền #{$refId}",
            ]);
        });
    }

    /**
     * Hoàn tiền tạm giữ về số dư khả dụng (rejected / cancelled / failed).
     */
    public function releaseHeldFunds(string $empCode, float $amount, string $refId, string $description = ''): void
    {
        DB::transaction(function () use ($empCode, $amount, $refId, $description) {
            $wallet = $this->getOrCreateWallet($empCode, true);
            $release = min($amount, (float) $wallet->held_balance);
            if ($release <= 0) {
                return;
            }

            $exists = StaffWalletTransaction::where('emp_code', $empCode)
                ->where('transaction_type', 'withdrawal_released')
                ->where('reference_type', 'withdrawal')
                ->where('reference_id', $refId)
                ->exists();
            if ($exists) {
                return;
            }

            $wallet->held_balance      = round((float) $wallet->held_balance - $release, 2);
            $wallet->available_balance = round((float) $wallet->available_balance + $release, 2);
            $wallet->version           = (int) $wallet->version + 1;
            $wallet->save();

            StaffWalletTransaction::create([
                'wallet_id'               => $wallet->id,
                'emp_code'                => $empCode,
                'transaction_type'        => 'withdrawal_released',
                'amount'                  => $release,
                'available_balance_after' => $wallet->available_balance,
                'held_balance_after'      => $wallet->held_balance,
                'reference_type'          => 'withdrawal',
                'reference_id'            => $refId,
                'description'             => $description ?: "Hoàn tiền tạm giữ #{$refId}",
            ]);
        });
    }

    /**
     * Tất toán trừ tiền tạm giữ khi rút tiền thành công.
     */
    public function deductHeldFunds(string $empCode, float $amount, string $refId, string $description = ''): void
    {
        DB::transaction(function () use ($empCode, $amount, $refId, $description) {
            $wallet = $this->getOrCreateWallet($empCode, true);
            $deduct = min($amount, (float) $wallet->held_balance);

            $exists = StaffWalletTransaction::where('emp_code', $empCode)
                ->where('transaction_type', 'withdrawal_completed')
                ->where('reference_type', 'withdrawal')
                ->where('reference_id', $refId)
                ->exists();
            if ($exists) {
                return;
            }

            $wallet->held_balance = round((float) $wallet->held_balance - $deduct, 2);
            $wallet->version      = (int) $wallet->version + 1;
            $wallet->save();

            StaffWalletTransaction::create([
                'wallet_id'               => $wallet->id,
                'emp_code'                => $empCode,
                'transaction_type'        => 'withdrawal_completed',
                'amount'                  => -$deduct,
                'available_balance_after' => $wallet->available_balance,
                'held_balance_after'      => $wallet->held_balance,
                'reference_type'          => 'withdrawal',
                'reference_id'            => $refId,
                'description'             => $description ?: "Hoàn tất chi trả rút tiền #{$refId}",
            ]);
        });
    }
}
