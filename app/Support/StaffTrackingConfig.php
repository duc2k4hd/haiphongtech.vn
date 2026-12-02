<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class StaffTrackingConfig
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';
    public const CACHE_KEY = 'staff_tracking_settings_v1';

    public const DEFAULTS = [
        'st_onsite_threshold'    => 30,
        'st_scroll_threshold'    => 60,
        'st_rate_limit'          => 60,
        'st_toast_duration'      => 5,
        'st_scroll_idle_enabled' => 1,
        'st_scroll_idle_timeout' => 10,
        'st_require_confirm'     => 0,
        'st_show_messages'       => 1,
        'st_payout_per_kpi'      => 0,
        'st_gear_password'       => 'hpt2026',
        'st_allowed_admins'      => '',
        'st_assign_version'      => 1,

        // Payment gateways
        'st_active_gateway'      => 'vietqr',
        'st_qr_duration'         => 15,
        'st_vietqr_bank_code'    => 'BIDV',
        'st_vietqr_account_no'   => '',
        'st_vietqr_account_name' => '',
        'st_vietqr_template'     => 'compact2',

        'st_sepay_api_token'     => '',
        'st_sepay_bank_account'  => '',
        'st_sepay_webhook_secret'=> '',
        'st_sepay_va_prefix'     => 'HPT',

        'st_momo_partner_code'   => '',
        'st_momo_access_key'     => '',
        'st_momo_secret_key'     => '',
        'st_momo_endpoint'       => 'https://test-payment.momo.vn/v2/gateway/api',

        'st_vnpay_tmn_code'      => '',
        'st_vnpay_hash_secret'   => '',
        'st_vnpay_url'           => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
        'st_vnpay_api_url'       => 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction',

        // 16 mẫu thông báo frontend
        'st_msg_countdown'       => 'Còn {seconds}s để hoàn thành lượt đọc...',
        'st_msg_scroll_prompt'   => 'Vui lòng cuộn xuống đọc tiếp bài viết ({percent}%/{target}%).',
        'st_msg_scroll_idle'     => 'Bạn đã dừng cuộn quá lâu, hãy tiếp tục đọc để tính giờ!',
        'st_msg_confirm_btn'     => 'Bấm vào đây để xác nhận hoàn thành',
        'st_msg_success'         => 'Đã ghi nhận lượt đọc hợp lệ! KPI đã được cập nhật.',
        'st_msg_already_done'    => 'Bạn đã hoàn thành đường dẫn này trong hôm nay rồi.',
        'st_msg_device_conflict' => 'Thiết bị này đã chạy nhiệm vụ này cho tài khoản khác hôm nay.',
        'st_msg_sunday_off'      => 'Hôm nay là Chủ nhật, nhiệm vụ tạm nghỉ.',
        'st_msg_holiday_off'     => 'Hôm nay là ngày nghỉ lễ, nhiệm vụ tạm nghỉ.',
        'st_msg_rate_limited'    => 'Thao tác quá nhanh, vui lòng chờ trước khi tiếp tục.',
        'st_msg_bot'             => 'Phát hiện tín hiệu trình duyệt bất thường.',
        'st_msg_missing_req'     => 'Chưa đủ điều kiện (Google Search, thời gian onsite hoặc độ sâu cuộn).',
        'st_msg_invalid_staff'   => 'Thông tin nhân sự không hợp lệ hoặc không tồn tại.',
        'st_msg_mismatch'        => 'Trang hiện tại không nằm trong nhiệm vụ hôm nay của bạn.',
        'st_msg_no_assignments'  => 'Hiện bạn chưa có nhiệm vụ nào đang hoạt động.',
        'st_msg_conn_failed'     => 'Lỗi kết nối máy chủ, vui lòng thử lại.',
    ];

    public static function all(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, 3600, function () {
            try {
                return Setting::where('key', 'like', 'st_%')
                    ->pluck('value', 'key')
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        });

        return array_merge(self::DEFAULTS, $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $val = self::get($key, $default);
        return ($val !== null && $val !== '') ? (int) $val : $default;
    }

    public static function getFloat(string $key, float $default = 0.0): float
    {
        $val = self::get($key, $default);
        return ($val !== null && $val !== '') ? (float) $val : $default;
    }

    public static function setMany(array $pairs): void
    {
        foreach ($pairs as $key => $value) {
            if (!str_starts_with((string) $key, 'st_')) {
                continue;
            }
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) ($value ?? '')]
            );
        }
        Cache::forget(self::CACHE_KEY);
    }

    public static function bumpAssignVersion(): int
    {
        $next = self::getInt('st_assign_version', 1) + 1;
        self::setMany(['st_assign_version' => $next]);
        return $next;
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    public static function normalizePath(string $urlOrPath): string
    {
        $path = parse_url(trim($urlOrPath), PHP_URL_PATH);
        if ($path === null || $path === false || $path === '') {
            $path = trim($urlOrPath);
        }
        $path = '/' . trim(mb_strtolower($path, 'UTF-8'), '/');
        return $path === '/' ? '/' : $path . '/';
    }

    public static function frontendPayload(): array
    {
        $cfg = self::all();
        return [
            'api_base'            => url('/api/tracking/v1'),
            'onsite_threshold'    => max(1, (int) $cfg['st_onsite_threshold']),
            'scroll_threshold'    => max(1, min(100, (int) $cfg['st_scroll_threshold'])),
            'toast_duration'      => max(1, min(60, (int) $cfg['st_toast_duration'])),
            'scroll_idle_enabled' => (int) $cfg['st_scroll_idle_enabled'] === 1,
            'scroll_idle_timeout' => max(3, (int) $cfg['st_scroll_idle_timeout']),
            'require_confirm'     => (int) $cfg['st_require_confirm'] === 1,
            'show_messages'       => (int) $cfg['st_show_messages'] === 1,
            'assign_version'      => (int) $cfg['st_assign_version'],
            'today'               => self::today(),
            'messages'            => [
                'countdown'       => $cfg['st_msg_countdown'],
                'scroll_prompt'   => $cfg['st_msg_scroll_prompt'],
                'scroll_idle'     => $cfg['st_msg_scroll_idle'],
                'confirm_btn'     => $cfg['st_msg_confirm_btn'],
                'success'         => $cfg['st_msg_success'],
                'already_done'    => $cfg['st_msg_already_done'],
                'device_conflict' => $cfg['st_msg_device_conflict'],
                'sunday_off'      => $cfg['st_msg_sunday_off'],
                'holiday_off'     => $cfg['st_msg_holiday_off'],
                'rate_limited'    => $cfg['st_msg_rate_limited'],
                'bot'             => $cfg['st_msg_bot'],
                'missing_req'     => $cfg['st_msg_missing_req'],
                'invalid_staff'   => $cfg['st_msg_invalid_staff'],
                'mismatch'        => $cfg['st_msg_mismatch'],
                'no_assignments'  => $cfg['st_msg_no_assignments'],
                'conn_failed'     => $cfg['st_msg_conn_failed'],
            ],
        ];
    }
}
