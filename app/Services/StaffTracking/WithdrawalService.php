<?php

namespace App\Services\StaffTracking;

use App\Models\StaffTracking\StaffBankAccount;
use App\Models\StaffTracking\StaffWithdrawal;
use App\Support\StaffTrackingConfig;
use Illuminate\Support\Facades\DB;

class WithdrawalService
{
    public const VALID_TRANSITIONS = [
        'pending_approval'        => ['approved', 'rejected', 'cancelled'],
        'approved'                => ['processing', 'paid', 'cancelled', 'reconciliation_required'],
        'processing'              => ['paid', 'failed', 'reconciliation_required'],
        'reconciliation_required' => ['paid', 'failed', 'cancelled'],
        'paid'                    => [],
        'rejected'                => [],
        'cancelled'               => [],
        'failed'                  => [],
    ];

    public function __construct(
        private readonly PayoutAndWalletService $walletService
    ) {
    }

    public static function isValidTransition(string $from, string $to): bool
    {
        return in_array($to, self::VALID_TRANSITIONS[$from] ?? [], true);
    }

    public static function generateWithdrawalCode(): string
    {
        $prefix = 'WD' . StaffTrackingConfig::now()->format('ymd');
        return $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    public function createWithdrawal(string $empCode, float $amount, ?StaffBankAccount $bankAccount = null): StaffWithdrawal
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Số tiền rút phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($empCode, $amount, $bankAccount) {
            $wallet = $this->walletService->getOrCreateWallet($empCode, true);
            $code = self::generateWithdrawalCode();

            $withdrawal = StaffWithdrawal::create([
                'withdrawal_code' => $code,
                'emp_code'        => $empCode,
                'wallet_id'       => $wallet->id,
                'bank_account_id' => $bankAccount?->id,
                'amount'          => $amount,
                'bank_code'       => $bankAccount?->bank_code ?? '',
                'bank_name'       => $bankAccount?->bank_name ?? '',
                'account_number'  => $bankAccount?->account_number ?? '',
                'account_name'    => $bankAccount?->account_name ?? '',
                'status'          => 'pending_approval',
                'requested_at'    => StaffTrackingConfig::now(),
                'version'         => 1,
            ]);

            $this->walletService->freezeFunds($empCode, $amount, $code, "Đóng băng yêu cầu rút tiền {$code}");

            return $withdrawal;
        });
    }

    public function updateStatus(StaffWithdrawal $withdrawal, string $newStatus, string $actor = '', ?string $reason = null, ?string $txId = null): StaffWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $newStatus, $actor, $reason, $txId) {
            $locked = StaffWithdrawal::where('id', $withdrawal->id)->lockForUpdate()->firstOrFail();

            if (!self::isValidTransition($locked->status, $newStatus)) {
                throw new \InvalidArgumentException("Không thể chuyển trạng thái từ {$locked->status} sang {$newStatus}.");
            }

            $now = StaffTrackingConfig::now();
            $locked->status = $newStatus;
            $locked->version = (int) $locked->version + 1;

            if ($newStatus === 'approved') {
                $locked->approved_at = $now;
                $locked->approved_by = $actor;
            } elseif ($newStatus === 'processing') {
                $locked->processed_at = $now;
            } elseif ($newStatus === 'paid') {
                $locked->paid_at = $now;
                if ($txId) {
                    $locked->sepay_transaction_id = $txId;
                }
                $this->walletService->deductHeldFunds($locked->emp_code, (float) $locked->amount, $locked->withdrawal_code);
            } elseif ($newStatus === 'rejected') {
                $locked->rejected_at = $now;
                $locked->rejected_by = $actor;
                $locked->rejection_reason = $reason;
                $this->walletService->releaseHeldFunds($locked->emp_code, (float) $locked->amount, $locked->withdrawal_code, "Từ chối rút tiền {$locked->withdrawal_code}");
            } elseif ($newStatus === 'cancelled') {
                $locked->cancelled_at = $now;
                $this->walletService->releaseHeldFunds($locked->emp_code, (float) $locked->amount, $locked->withdrawal_code, "Hủy rút tiền {$locked->withdrawal_code}");
            } elseif ($newStatus === 'failed') {
                $locked->failed_at = $now;
                $locked->failure_reason = $reason;
                // Hoàn thiện theo Recommended Improvement #4: giải phóng tiền tạm giữ khi lỗi chuyển khoản
                $this->walletService->releaseHeldFunds($locked->emp_code, (float) $locked->amount, $locked->withdrawal_code, "Chuyển khoản thất bại {$locked->withdrawal_code}");
            }

            $locked->save();
            return $locked;
        });
    }
}
