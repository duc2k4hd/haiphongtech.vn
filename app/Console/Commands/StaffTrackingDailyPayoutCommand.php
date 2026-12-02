<?php

namespace App\Console\Commands;

use App\Services\StaffTracking\KpiCalculationService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Support\StaffTrackingConfig;
use Illuminate\Console\Command;

class StaffTrackingDailyPayoutCommand extends Command
{
    protected $signature = 'staff-tracking:daily-payout {--date= : Ngày kết chuyển (YYYY-MM-DD), mặc định hôm qua}';
    protected $description = 'Tự động đóng nhiệm vụ hết hạn và kết chuyển tính tiền payout cho các nhiệm vụ đã kết thúc.';

    public function handle(KpiCalculationService $kpiService, PayoutAndWalletService $payoutService): int
    {
        $targetDate = $this->option('date')
            ?: StaffTrackingConfig::now()->subDay()->format('Y-m-d');

        $expired = $kpiService->autoExpireAssignments($payoutService);
        $payoutCount = $payoutService->createPayoutRecordsForDate($targetDate);

        $this->info("[{$targetDate}] Đã đóng {$expired} nhiệm vụ hết hạn, cập nhật {$payoutCount} bản ghi payout.");
        return self::SUCCESS;
    }
}
