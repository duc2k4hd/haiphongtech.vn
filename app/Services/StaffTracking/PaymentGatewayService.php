<?php

namespace App\Services\StaffTracking;

use App\Models\StaffTracking\StaffPayout;
use App\Support\StaffTrackingConfig;
use Illuminate\Support\Facades\Http;

class PaymentGatewayService
{
    /**
     * Tạo QR thanh toán theo cổng đang kích hoạt (VietQR / SePay / MoMo / VNPAY).
     */
    public function generatePaymentQr(float $amount, string $description, string $orderRef, array $recipient = []): array
    {
        $gateway = (string) StaffTrackingConfig::get('st_active_gateway', 'vietqr');
        $ttlMinutes = max(1, StaffTrackingConfig::getInt('st_qr_duration', 15));
        $expiresAt = StaffTrackingConfig::now()->addMinutes($ttlMinutes);

        if ($gateway === 'vietqr') {
            $bankCode = $recipient['bank_code'] ?: (string) StaffTrackingConfig::get('st_vietqr_bank_code', 'BIDV');
            $accountNo = $recipient['account_number'] ?: (string) StaffTrackingConfig::get('st_vietqr_account_no', '');
            $accountName = $recipient['account_name'] ?: (string) StaffTrackingConfig::get('st_vietqr_account_name', '');
            $template = (string) StaffTrackingConfig::get('st_vietqr_template', 'compact2');

            if ($accountNo === '') {
                return ['success' => false, 'message' => 'Chưa có số tài khoản nhận tiền để tạo mã VietQR.'];
            }

            $qrUrl = sprintf(
                'https://img.vietqr.io/image/%s-%s-%s.png?amount=%d&addInfo=%s&accountName=%s',
                rawurlencode($bankCode),
                rawurlencode($accountNo),
                rawurlencode($template),
                (int) round($amount),
                rawurlencode($description),
                rawurlencode($accountName)
            );

            return [
                'success'    => true,
                'gateway'    => 'vietqr',
                'qr_url'     => $qrUrl,
                'qr_text'    => $qrUrl,
                'order_ref'  => $orderRef,
                'expires_at' => $expiresAt->toIso8601String(),
                'ttl_seconds'=> $ttlMinutes * 60,
            ];
        }

        if ($gateway === 'sepay') {
            $vaAccount = (string) StaffTrackingConfig::get('st_sepay_bank_account', '');
            $vaPrefix  = (string) StaffTrackingConfig::get('st_sepay_va_prefix', 'HPT');
            if ($vaAccount === '') {
                return ['success' => false, 'message' => 'Chưa cấu hình tài khoản SePay BIDV VA.'];
            }
            $content = trim("{$vaPrefix} {$orderRef}");
            $qrUrl = sprintf(
                'https://qr.sepay.vn/img?acc=%s&bank=BIDV&amount=%d&des=%s',
                rawurlencode($vaAccount),
                (int) round($amount),
                rawurlencode($content)
            );
            return [
                'success'    => true,
                'gateway'    => 'sepay',
                'qr_url'     => $qrUrl,
                'qr_text'    => $content,
                'order_ref'  => $orderRef,
                'expires_at' => $expiresAt->toIso8601String(),
                'ttl_seconds'=> $ttlMinutes * 60,
            ];
        }

        if ($gateway === 'momo') {
            $partnerCode = (string) StaffTrackingConfig::get('st_momo_partner_code', '');
            $accessKey   = (string) StaffTrackingConfig::get('st_momo_access_key', '');
            $secretKey   = (string) StaffTrackingConfig::get('st_momo_secret_key', '');
            $endpoint    = rtrim((string) StaffTrackingConfig::get('st_momo_endpoint', ''), '/');

            if ($partnerCode === '' || $accessKey === '' || $secretKey === '' || $endpoint === '') {
                return ['success' => false, 'message' => 'Chưa cấu hình đầy đủ thông tin MoMo API.'];
            }

            $requestId = $orderRef . '_' . time();
            $ipnUrl = url('/api/staff-tracking/v1/momo-ipn');
            $redirectUrl = url('/admin/staff-tracking/payouts');
            $intAmount = (int) round($amount);
            $rawHash = "accessKey={$accessKey}&amount={$intAmount}&extraData=&ipnUrl={$ipnUrl}&orderId={$orderRef}&orderInfo={$description}&partnerCode={$partnerCode}&redirectUrl={$redirectUrl}&requestId={$requestId}&requestType=captureWallet";
            $signature = hash_hmac('sha256', $rawHash, $secretKey);

            $res = Http::timeout(10)->post("{$endpoint}/create", [
                'partnerCode' => $partnerCode,
                'accessKey'   => $accessKey,
                'requestId'   => $requestId,
                'amount'      => $intAmount,
                'orderId'     => $orderRef,
                'orderInfo'   => $description,
                'redirectUrl' => $redirectUrl,
                'ipnUrl'      => $ipnUrl,
                'extraData'   => '',
                'requestType' => 'captureWallet',
                'signature'   => $signature,
                'lang'        => 'vi',
            ]);

            if ($res->successful() && !empty($res->json('qrCodeUrl'))) {
                return [
                    'success'    => true,
                    'gateway'    => 'momo',
                    'qr_url'     => $res->json('qrCodeUrl'),
                    'pay_url'    => $res->json('payUrl'),
                    'order_ref'  => $orderRef,
                    'expires_at' => $expiresAt->toIso8601String(),
                    'ttl_seconds'=> $ttlMinutes * 60,
                ];
            }

            return ['success' => false, 'message' => $res->json('message') ?: 'Không thể tạo QR MoMo.'];
        }

        if ($gateway === 'vnpay') {
            $tmnCode    = (string) StaffTrackingConfig::get('st_vnpay_tmn_code', '');
            $hashSecret = (string) StaffTrackingConfig::get('st_vnpay_hash_secret', '');
            $vnpUrl     = (string) StaffTrackingConfig::get('st_vnpay_url', '');
            if ($tmnCode === '' || $hashSecret === '' || $vnpUrl === '') {
                return ['success' => false, 'message' => 'Chưa cấu hình đầy đủ thông tin VNPAY.'];
            }

            $inputData = [
                'vnp_Version'    => '2.1.0',
                'vnp_TmnCode'    => $tmnCode,
                'vnp_Amount'     => (int) round($amount) * 100,
                'vnp_Command'    => 'pay',
                'vnp_CreateDate' => StaffTrackingConfig::now()->format('YmdHis'),
                'vnp_CurrCode'   => 'VND',
                'vnp_IpAddr'     => request()->ip() ?? '127.0.0.1',
                'vnp_Locale'     => 'vn',
                'vnp_OrderInfo'  => $description,
                'vnp_OrderType'  => 'other',
                'vnp_ReturnUrl'  => url('/admin/staff-tracking/payouts'),
                'vnp_TxnRef'     => $orderRef,
                'vnp_ExpireDate' => $expiresAt->format('YmdHis'),
            ];
            ksort($inputData);
            $hashData = http_build_query($inputData, '', '&', PHP_QUERY_RFC3986);
            $secureHash = hash_hmac('sha512', $hashData, $hashSecret);
            $payUrl = $vnpUrl . '?' . $hashData . '&vnp_SecureHash=' . $secureHash;

            return [
                'success'    => true,
                'gateway'    => 'vnpay',
                'qr_url'     => $payUrl,
                'pay_url'    => $payUrl,
                'order_ref'  => $orderRef,
                'expires_at' => $expiresAt->toIso8601String(),
                'ttl_seconds'=> $ttlMinutes * 60,
            ];
        }

        return ['success' => false, 'message' => 'Cổng thanh toán không hợp lệ.'];
    }

    /**
     * Kiểm tra kết nối cổng thanh toán từ màn hình Cài đặt Admin.
     */
    public function testConnection(string $gateway): array
    {
        if ($gateway === 'sepay') {
            $token = (string) StaffTrackingConfig::get('st_sepay_api_token', '');
            if ($token === '') {
                return ['success' => false, 'message' => 'Chưa nhập SePay API Token.'];
            }
            $res = Http::withToken($token)->timeout(8)->get('https://my.sepay.vn/userapi/transactions/list?limit=1');
            return $res->successful()
                ? ['success' => true, 'message' => 'Kết nối SePay API thành công!']
                : ['success' => false, 'message' => 'SePay trả về mã lỗi HTTP ' . $res->status()];
        }

        if ($gateway === 'momo') {
            $partner = (string) StaffTrackingConfig::get('st_momo_partner_code', '');
            $access  = (string) StaffTrackingConfig::get('st_momo_access_key', '');
            $secret  = (string) StaffTrackingConfig::get('st_momo_secret_key', '');
            if ($partner === '' || $access === '' || $secret === '') {
                return ['success' => false, 'message' => 'Chưa cấu hình đầy đủ Partner Code / Access Key / Secret Key MoMo.'];
            }
            return ['success' => true, 'message' => 'Cấu hình MoMo hợp lệ và sẵn sàng tạo QR.'];
        }

        if ($gateway === 'vnpay') {
            $tmn = (string) StaffTrackingConfig::get('st_vnpay_tmn_code', '');
            $sec = (string) StaffTrackingConfig::get('st_vnpay_hash_secret', '');
            if ($tmn === '' || $sec === '') {
                return ['success' => false, 'message' => 'Chưa nhập VNPAY TMN Code / Hash Secret.'];
            }
            return ['success' => true, 'message' => 'Cấu hình VNPAY hợp lệ và sẵn sàng tạo giao dịch.'];
        }

        return ['success' => false, 'message' => 'Cổng không được hỗ trợ kiểm tra.'];
    }

    /**
     * Xác thực sai số tiền webhook (chấp nhận <= 1000 VNĐ).
     */
    public static function isAmountWithinTolerance(float $expected, float $received): bool
    {
        return abs($expected - $received) <= 1000.0;
    }

    public function verifyVnpaySignature(array $params): bool
    {
        $secret = (string) StaffTrackingConfig::get('st_vnpay_hash_secret', '');
        if ($secret === '' || empty($params['vnp_SecureHash'])) {
            return false;
        }
        $receivedHash = (string) $params['vnp_SecureHash'];
        unset($params['vnp_SecureHash'], $params['vnp_SecureHashType']);
        ksort($params);
        $hashData = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $expectedHash = hash_hmac('sha512', $hashData, $secret);
        return hash_equals(strtolower($expectedHash), strtolower($receivedHash));
    }
}
