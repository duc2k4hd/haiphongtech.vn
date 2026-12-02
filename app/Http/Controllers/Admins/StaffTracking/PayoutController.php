<?php

namespace App\Http\Controllers\Admins\StaffTracking;

use App\Http\Controllers\Controller;
use App\Models\StaffTracking\StaffAssignment;
use App\Models\StaffTracking\StaffPayout;
use App\Models\StaffTracking\StaffPersonnel;
use App\Models\StaffTracking\StaffWithdrawal;
use App\Services\StaffTracking\PaymentGatewayService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Services\StaffTracking\WithdrawalService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PayoutController extends Controller
{
    public function __construct(
        private readonly PayoutAndWalletService $payoutService,
        private readonly PaymentGatewayService $gatewayService,
        private readonly WithdrawalService $withdrawalService
    ) {
    }

    public function index()
    {
        $assignments = StaffAssignment::orderByDesc('id')->get(['id', 'title', 'period_type', 'period_value', 'status']);
        return view('admins.pages.staff_tracking.payouts', compact('assignments'));
    }

    public function apiList(Request $request): JsonResponse
    {
        $query = StaffPayout::with('assignment:id,title')->orderByDesc('id');
        if ($request->filled('assignment_id')) {
            $query->where('assignment_id', (int) $request->input('assignment_id'));
        }
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }
        $payouts = $query->get();

        // Map thông tin ngân hàng theo emp_code
        $empCodes = $payouts->pluck('emp_code')->unique()->all();
        $bankMap = StaffPersonnel::whereIn('emp_code', $empCodes)
            ->get(['emp_code', 'bank_code', 'account_number', 'account_name', 'phone'])
            ->keyBy(fn ($p) => mb_strtolower($p->emp_code, 'UTF-8'));

        $rows = $payouts->map(function (StaffPayout $p) use ($bankMap) {
            $person = $bankMap->get(mb_strtolower($p->emp_code, 'UTF-8'));
            $arr = $p->toArray();
            $arr['assignment_title'] = $p->assignment?->title ?? "Nhiệm vụ #{$p->assignment_id}";
            $arr['remaining_amount'] = max(0, (float) $p->amount - (float) $p->paid_amount);
            $arr['bank_code']        = $person?->bank_code ?? '';
            $arr['account_number']   = $person?->account_number ?? '';
            $arr['account_name']     = $person?->account_name ?? '';
            return $arr;
        });

        // Nhóm theo SĐT (nếu có nhiều nhân sự dùng chung SĐT / STK)
        $phoneGroups = [];
        foreach ($rows as $row) {
            $groupKey = trim((string) $row['phone']) !== '' ? 'phone_' . trim((string) $row['phone']) : 'emp_' . $row['emp_code'];
            if (!isset($phoneGroups[$groupKey])) {
                $phoneGroups[$groupKey] = [
                    'group_key'        => $groupKey,
                    'phone'            => $row['phone'],
                    'user_names'       => [],
                    'emp_codes'        => [],
                    'payout_ids'       => [],
                    'bank_code'        => $row['bank_code'],
                    'account_number'   => $row['account_number'],
                    'account_name'     => $row['account_name'],
                    'total_amount'     => 0,
                    'paid_amount'      => 0,
                    'remaining_amount' => 0,
                    'status'           => 'paid',
                ];
            }
            $phoneGroups[$groupKey]['user_names'][] = $row['user_name'];
            $phoneGroups[$groupKey]['emp_codes'][] = $row['emp_code'];
            $phoneGroups[$groupKey]['payout_ids'][] = $row['id'];
            $phoneGroups[$groupKey]['total_amount'] += (float) $row['amount'];
            $phoneGroups[$groupKey]['paid_amount'] += (float) $row['paid_amount'];
            $phoneGroups[$groupKey]['remaining_amount'] += (float) $row['remaining_amount'];
            if ($row['status'] !== 'paid') {
                $phoneGroups[$groupKey]['status'] = 'unpaid';
            }
        }

        return response()->json([
            'success'      => true,
            'data'         => $rows->values(),
            'phone_groups' => array_values($phoneGroups),
        ]);
    }

    public function apiRecalculate(Request $request): JsonResponse
    {
        if ($request->filled('assignment_id')) {
            $assign = StaffAssignment::findOrFail((int) $request->input('assignment_id'));
            $res = $this->payoutService->calculateSingleAssignmentPayout($assign);
            return response()->json(['success' => true, 'message' => 'Đã tính lại hoa hồng cho nhiệm vụ (' . count($res) . ' bản ghi).']);
        }

        $dateStr = $request->input('date', StaffTrackingConfig::today());
        $count = $this->payoutService->createPayoutRecordsForDate($dateStr);
        return response()->json(['success' => true, 'message' => "Đã đồng bộ tính tiền ({$count} bản ghi)."]);
    }

    public function apiPay($id): JsonResponse
    {
        $payout = StaffPayout::findOrFail($id);
        $this->payoutService->markPayoutPaid($payout);
        return response()->json(['success' => true, 'message' => "Đã xác nhận thanh toán cho {$payout->user_name}."]);
    }

    public function apiPayAll($assignmentId): JsonResponse
    {
        $payouts = StaffPayout::where('assignment_id', $assignmentId)->where('status', 'unpaid')->get();
        foreach ($payouts as $p) {
            $this->payoutService->markPayoutPaid($p);
        }
        return response()->json(['success' => true, 'message' => 'Đã xác nhận thanh toán toàn bộ (' . $payouts->count() . ' khoản).']);
    }

    public function apiPayPhoneGroup(Request $request, $assignmentId): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('payout_ids', []))));
        $payouts = StaffPayout::whereIn('id', $ids)->get();
        foreach ($payouts as $p) {
            $this->payoutService->markPayoutPaid($p);
        }
        return response()->json(['success' => true, 'message' => 'Đã xác nhận thanh toán cho nhóm (' . $payouts->count() . ' khoản).']);
    }

    public function apiGenerateQr($id): JsonResponse
    {
        $payout = StaffPayout::findOrFail($id);
        $remaining = max(0.0, (float) $payout->amount - (float) $payout->paid_amount);
        if ($remaining <= 0) {
            return response()->json(['success' => false, 'message' => 'Khoản này đã thanh toán đủ.'], 400);
        }

        $person = StaffPersonnel::whereRaw('LOWER(emp_code) = ?', [mb_strtolower($payout->emp_code, 'UTF-8')])->first();
        $orderRef = 'HPT' . $payout->id . 'T' . time();
        $qr = $this->gatewayService->generatePaymentQr(
            $remaining,
            "Tra thuong {$payout->emp_code} {$orderRef}",
            $orderRef,
            [
                'bank_code'      => $person?->bank_code ?? '',
                'account_number' => $person?->account_number ?? '',
                'account_name'   => $person?->account_name ?? '',
            ]
        );

        if (empty($qr['success'])) {
            return response()->json($qr, 400);
        }

        $payout->update([
            'bidv_order_id' => $orderRef,
            'qr_code'       => $qr['qr_url'] ?? '',
            'qr_expires_at' => $qr['expires_at'] ?? null,
        ]);

        return response()->json(array_merge($qr, ['payout_id' => $payout->id, 'amount' => $remaining]));
    }

    public function apiExpireQr($id): JsonResponse
    {
        $payout = StaffPayout::findOrFail($id);
        $payout->update(['qr_code' => null, 'qr_expires_at' => null]);
        return response()->json(['success' => true]);
    }

    public function apiStatus($id): JsonResponse
    {
        $payout = StaffPayout::findOrFail($id);
        return response()->json([
            'success'     => true,
            'status'      => $payout->status,
            'paid_amount' => (float) $payout->paid_amount,
        ]);
    }

    public function apiWithdrawalsList(): JsonResponse
    {
        $items = StaffWithdrawal::orderByDesc('id')->limit(100)->get();
        return response()->json(['success' => true, 'data' => $items]);
    }

    public function apiWithdrawalTransition(Request $request, $id): JsonResponse
    {
        $withdrawal = StaffWithdrawal::findOrFail($id);
        $newStatus = (string) $request->input('status', '');
        $actor = Auth::guard('admin')->user()?->name ?? 'Admin';

        try {
            $updated = $this->withdrawalService->updateStatus(
                $withdrawal,
                $newStatus,
                $actor,
                $request->input('reason'),
                $request->input('transaction_id')
            );
            return response()->json(['success' => true, 'data' => $updated]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
