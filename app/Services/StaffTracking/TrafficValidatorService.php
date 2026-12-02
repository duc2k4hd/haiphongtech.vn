<?php

namespace App\Services\StaffTracking;

use App\Support\StaffTrackingConfig;

class TrafficValidatorService
{
    public const BAD_WORDS = [
        'đù', 'đm', 'đmm', 'địt', 'dit', 'loz', 'lồn', 'lon', 'cặc', 'cac', 'buồi', 'buoi',
        'vcl', 'vl', 'vcc', 'đéo', 'deo', 'phò', 'pho', 'điếm', 'diem', 'đĩ', 'chó',
        'fuck', 'shit', 'bitch', 'asshole', 'cunt', 'dick', 'hack', 'hacker', 'h@ck', 'h@cker', 'ion',
        'h@ck3r', 'h@ck3rr',
    ];

    /**
     * Kiểm tra chuỗi định danh an toàn & không chứa từ cấm.
     */
    public static function isSafeText(string $value): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }
        if (!preg_match('/^[\p{L}\p{N}\s\.\-\_\,\(\)]+$/u', $trimmed)) {
            return false;
        }
        $lower = mb_strtolower($trimmed, 'UTF-8');
        foreach (self::BAD_WORDS as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/iu', $lower)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Kiểm tra User-Agent có phải bot/headless/CLI hoặc trình duyệt không hợp lệ hay không.
     * Hỗ trợ đầy đủ trình duyệt di động (Safari iOS, Chrome Android, Samsung, Opera, UC, WebView).
     */
    public static function isSuspiciousUserAgent(?string $userAgent): bool
    {
        $ua = trim((string) $userAgent);
        if ($ua === '' || mb_strlen($ua) < 12) {
            return true;
        }

        $botPatterns = [
            'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
            'webdriver', 'curl/', 'wget/', 'python-requests', 'aiohttp', 'httpclient',
            'scrapy', 'postmanruntime', 'insomnia', 'googlebot', 'bingbot', 'yandexbot',
            'baiduspider', 'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'petalbot',
        ];
        $uaLower = strtolower($ua);
        foreach ($botPatterns as $pattern) {
            if (str_contains($uaLower, $pattern)) {
                return true;
            }
        }

        // Phải có dấu hiệu trình duyệt phổ thông (Desktop hoặc Mobile)
        $validBrowserTokens = [
            'mozilla/', 'chrome/', 'safari/', 'firefox/', 'edg/', 'opr/', 'opera',
            'samsungbrowser', 'ucbrowser', 'crios/', 'fxios/', 'applewebkit/', 'wv)',
        ];
        foreach ($validBrowserTokens as $token) {
            if (str_contains($uaLower, $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Phân tích Device Type & Browser từ User-Agent.
     */
    public static function parseDeviceInfo(?string $userAgent): array
    {
        $ua = strtolower((string) $userAgent);
        $deviceType = 'desktop';
        if (str_contains($ua, 'ipad') || str_contains($ua, 'tablet')) {
            $deviceType = 'tablet';
        } elseif (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')) {
            $deviceType = 'mobile';
        }

        $browser = 'Other';
        if (str_contains($ua, 'edg/') || str_contains($ua, 'edga/') || str_contains($ua, 'edgios/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'samsungbrowser')) {
            $browser = 'Samsung Internet';
        } elseif (str_contains($ua, 'opr/') || str_contains($ua, 'opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'coccoc')) {
            $browser = 'Cốc Cốc';
        } elseif (str_contains($ua, 'chrome/') || str_contains($ua, 'crios/')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'firefox/') || str_contains($ua, 'fxios/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'safari/')) {
            $browser = 'Safari';
        }

        return ['device_type' => $deviceType, 'browser' => $browser];
    }

    /**
     * Kiểm tra điều kiện tối thiểu 5 lớp để được lưu hợp lệ (is_valid = 1).
     */
    public static function canSave(array $data): bool
    {
        // Lớp 0: Referrer phải xuất phát từ Google Search
        $refToCheck = !empty($data['initial_referrer'])
            ? (string) $data['initial_referrer']
            : (string) ($data['referrer'] ?? '');
        if ($refToCheck === '' || !str_contains(strtolower($refToCheck), 'google.')) {
            return false;
        }

        // Lớp 1 & Lớp 4 (trần thời gian): Thời gian onsite và % cuộn trang
        $onsiteThreshold = max(1, StaffTrackingConfig::getInt('st_onsite_threshold', 30));
        $scrollThreshold = max(1, min(100, StaffTrackingConfig::getInt('st_scroll_threshold', 60)));

        $duration = (int) ($data['duration'] ?? 0);
        if ($duration < $onsiteThreshold || $duration > ($onsiteThreshold + 1200)) {
            return false;
        }

        if (!isset($data['max_scroll'])) {
            return false;
        }
        $maxScroll = (int) $data['max_scroll'];
        if ($maxScroll < $scrollThreshold || $maxScroll > 100) {
            return false;
        }

        // Lớp 2 & 3: Đầy đủ 4 trường định danh, an toàn ký tự & không chứa từ cấm
        $userName  = trim((string) ($data['user_name'] ?? ''));
        $empCode   = trim((string) ($data['emp_code'] ?? ''));
        $classCode = trim((string) ($data['class_code'] ?? ''));
        $team      = trim((string) ($data['team'] ?? ''));

        if ($userName === '' || $empCode === '' || $classCode === '' || $team === '') {
            return false;
        }

        if (
            !self::isSafeText($userName) ||
            !self::isSafeText($empCode) ||
            !self::isSafeText($classCode) ||
            !self::isSafeText($team)
        ) {
            return false;
        }

        // Lớp 5: Tính nhất quán hành vi (Behavior Coherence)
        $events = $data['events'] ?? [];
        if (empty($events) || !is_array($events)) {
            return false;
        }

        $scrollDepths = [];
        foreach ($events as $ev) {
            if (!is_array($ev)) {
                return false;
            }
            $type   = (string) ($ev['type'] ?? '');
            $offset = (int) ($ev['offset'] ?? 0);
            if ($offset < 0) {
                return false;
            }
            if ($type === 'scroll') {
                $scrollDepths[] = (int) ($ev['data']['depth'] ?? 0);
            }
        }

        if (count($scrollDepths) < 1 && $maxScroll < $scrollThreshold) {
            return false;
        }

        $prevDepth = -1;
        foreach ($scrollDepths as $depth) {
            if ($depth < $prevDepth) {
                return false;
            }
            $prevDepth = $depth;
        }

        if (!empty($scrollDepths) && $scrollDepths[0] === 100 && count($scrollDepths) === 1 && $duration < 5) {
            return false;
        }

        return true;
    }
}
