<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffTracking\StaffPayout;
use App\Services\StaffTracking\PaymentGatewayService;
use App\Services\StaffTracking\PayoutAndWalletService;
use App\Support\StaffTrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffTrackingWebhookController extends Controller
{
    public function __construct(
        private readonly PayoutAndWalletService $payoutService,
        private readonly PaymentGatewayService $gatewayService
    ) {
    }

    /**
     * Webhook từ SePay (xác nhận chuyển khoản BIDV VA / QR).
     */
    public function sepayWebhook(Request $request): JsonResponse
    {
        $secret = (string) StaffTrackingConfig::get('st_sepay_webhook_secret', '');
        if ($secret !== '') {
            $authHeader = (string) $request->header('Authorization', '');
            $token = str_starts_with($authHeader, 'Apikey ') ? trim(substr($authHeader, 7)) : trim($authHeader);
            if ($token === '' || !hash_equals($secret, $token)) {
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 401);
            }
        }

        $txId = trim((string) ($request->input('id') ?? $request->input('referenceCode') ?? ''));
        $transferAmount = (float) ($request->input('transferAmount') ?? 0);
        $content = (string) ($request->input('content') ?? $request->input('description') ?? '');

        if ($txId === '' || $transferAmount <= 0) {
            return response()->json(['success' => false, 'message' => 'Invalid payload'], 400);
        }

        // Chống trùng lặp mã giao dịch
        if (StaffPayout::where('sepay_transaction_id', $txId)->where('status', 'paid')->exists()) {
            return response()->json(['success' => true, 'message' => 'Duplicate ignored']);
        }

        // Tìm payout đang chờ thanh toán khớp bidv_order_id trong nội dung chuyển khoản
        $payout = StaffPayout::where('status', 'unpaid')
            ->whereNotNull('bidv_order_id')
            ->get()
            ->first(fn ($p) => str_contains(strtoupper($content), strtoupper((string) $p->bidv_order_id)));

        if (!$payout) {
            return response()->json(['success' => false, 'message' => 'Payout not found'], 404);
        }

        if ($payout->qr_expires_at && $payout->qr_expires_at->isPast()) {
            return response()->json(['success' => false, 'message' => 'QR expired'], 400);
        }

        $expected = max(0.0, (float) $payout->amount - (float) $payout->paid_amount);
        if (!PaymentGatewayService::isAmountWithinTolerance($expected, $transferAmount)) {
            return response()->json(['success' => false, 'message' => 'Amount mismatch'], 400);
        }

        $this->payoutService->markPayoutPaid($payout, $txId);

        return response()->json(['success' => true, 'message' => 'Processed']);
    }

    /**
     * IPN từ MoMo.
     */
    public function momoIpn(Request $request): JsonResponse
    {
        $secret = (string) StaffTrackingConfig::get('st_momo_secret_key', '');
        $accessKey = (string) StaffTrackingConfig::get('st_momo_access_key', '');
        $receivedSig = (string) $request->input('signature', '');

        if ($secret === '' || $receivedSig === '') {
            return response()->json(['message' => 'Invalid config'], 400);
        }

        $rawHash = sprintf(
            'accessKey=%s&amount=%s&extraData=%s&message=%s&orderId=%s&orderInfo=%s&orderType=%s&partnerCode=%s&payType=%s&requestId=%s&responseTime=%s&resultCode=%s&transId=%s',
            $accessKey,
            $request->input('amount', ''),
            $request->input('extraData', ''),
            $request->input('message', ''),
            $request->input('orderId', ''),
            $request->input('orderInfo', ''),
            $request->input('orderType', ''),
            $request->input('partnerCode', ''),
            $request->input('payType', ''),
            $request->input('requestId', ''),
            $request->input('responseTime', ''),
            $request->input('resultCode', ''),
            $request->input('transId', '')
        );
        $expectedSig = hash_hmac('sha256', $rawHash, $secret);
        if (!hash_equals($expectedSig, $receivedSig)) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        if ((int) $request->input('resultCode') !== 0) {
            return response()->json(['message' => 'Payment failed']);
        }

        $orderId = (string) $request->input('orderId', '');
        $transId = (string) $request->input('transId', '');
        $amount  = (float) $request->input('amount', 0);

        $payout = StaffPayout::where('bidv_order_id', $orderId)->first();
        if ($payout && $payout->status !== 'paid') {
            $expected = max(0.0, (float) $payout->amount - (float) $payout->paid_amount);
            if (PaymentGatewayService::isAmountWithinTolerance($expected, $amount)) {
                $this->payoutService->markPayoutPaid($payout, $transId);
            }
        }

        return response()->json(['message' => 'OK']);
    }

    /**
     * IPN từ VNPAY.
     */
    public function vnpayIpn(Request $request): JsonResponse
    {
        $params = $request->all();
        if (!$this->gatewayService->verifyVnpaySignature($params)) {
            return response()->json(['RspCode' => '97', 'Message' => 'Invalid signature']);
        }

        $orderId = (string) ($params['vnp_TxnRef'] ?? '');
        $transId = (string) ($params['vnp_TransactionNo'] ?? '');
        $amount  = ((float) ($params['vnp_Amount'] ?? 0)) / 100;
        $rspCode = (string) ($params['vnp_ResponseCode'] ?? '');

        $payout = StaffPayout::where('bidv_order_id', $orderId)->first();
        if (!$payout) {
            return response()->json(['RspCode' => '01', 'Message' => 'Order not found']);
        }

        if ($payout->status === 'paid') {
            return response()->json(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        }

        $expected = max(0.0, (float) $payout->amount - (float) $payout->paid_amount);
        if (!PaymentGatewayService::isAmountWithinTolerance($expected, $amount)) {
            return response()->json(['RspCode' => '04', 'Message' => 'Invalid amount']);
        }

        if ($rspCode === '00') {
            $this->payoutService->markPayoutPaid($payout, $transId);
        }

        return response()->json(['RspCode' => '00', 'Message' => 'Confirm Success']);
    }
}
