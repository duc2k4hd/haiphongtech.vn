<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SeoHeadersAndMetaMiddleware
{
    /**
     * Chuẩn hóa đồng bộ meta robots & canonical trên toàn bộ trang Client:
     * 1. Mọi URL có query string (?, =, bộ lọc, tìm kiếm, UTM...) -> noindex, follow + canonical về trang chính không có ?.
     * 2. Các trang tiện ích riêng tư (/cart, /gio-hang, /bao-gia) -> noindex, nofollow.
     * 3. Các trang sạch hợp lệ -> giữ nguyên index, follow & canonical sạch không có ?.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Bỏ qua Admin, API, redirect, JSON, file tải về
        if (
            !$request->isMethod('GET') ||
            $request->is('admin') ||
            $request->is('admin/*') ||
            $request->is('api/*') ||
            $response->isRedirection() ||
            $response->getStatusCode() >= 400
        ) {
            return $response;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && !str_contains(strtolower($contentType), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || stripos($content, '</head>') === false) {
            return $response;
        }

        $rawUri = (string) $request->server->get('REQUEST_URI', $request->getRequestUri());
        $queryString = (string) ($request->getQueryString() ?? '');
        $hasQueryChars = str_contains($rawUri, '?') || str_contains($rawUri, '=') || $queryString !== '';

        $path = '/' . ltrim($request->getPathInfo(), '/');
        $trimmedPath = trim($path, '/');

        // Các trang tiện ích / giỏ hàng / báo giá: noindex, nofollow
        $isUtilityNoIndex = in_array($trimmedPath, ['cart', 'gio-hang', 'bao-gia'], true);

        // Tạo URL canonical sạch không chứa ? hoặc query params (và chuẩn bỏ /page/{n} nếu có)
        $cleanPath = preg_replace('#/page/\d+/?$#i', '/', $path) ?: '/';
        $cleanCanonical = rtrim($request->getSchemeAndHttpHost(), '/') . ($cleanPath === '/' ? '/' : $cleanPath);

        if ($isUtilityNoIndex) {
            $content = $this->upsertMetaRobots($content, 'noindex, nofollow');
            if (!$response->headers->has('X-Robots-Tag')) {
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            }
            $response->setContent($content);
            return $response;
        }

        if ($hasQueryChars) {
            // Mọi trang có ?= hay tham số lọc/tìm kiếm -> bắt buộc noindex, follow + canonical về trang chính không có ?
            $content = $this->upsertMetaRobots($content, 'noindex, follow');
            $content = $this->upsertCanonical($content, $cleanCanonical);
            if (strtolower((string) config('app.env')) === 'production') {
                $response->headers->set('X-Robots-Tag', 'noindex, follow');
            }
            $response->setContent($content);
            return $response;
        }

        // Trang sạch không có ?: đảm bảo canonical không bị dính ? nếu có
        if (preg_match('/<link\s+[^>]*rel=["\']canonical["\'][^>]*href=["\']([^"\']*\?[^"\']*)["\'][^>]*>/i', $content)) {
            $content = $this->upsertCanonical($content, $cleanCanonical);
            $response->setContent($content);
        }

        return $response;
    }

    private function upsertMetaRobots(string $html, string $robotsValue): string
    {
        $escaped = htmlspecialchars($robotsValue, ENT_QUOTES, 'UTF-8');
        $tag = '<meta name="robots" content="' . $escaped . '">';

        if (preg_match('/<meta\s+[^>]*name=["\']robots["\'][^>]*>/i', $html)) {
            return (string) preg_replace('/<meta\s+[^>]*name=["\']robots["\'][^>]*>/i', $tag, $html, 1);
        }

        return (string) preg_replace('/<\/head>/i', "    {$tag}\n</head>", $html, 1);
    }

    private function upsertCanonical(string $html, string $canonicalUrl): string
    {
        $escaped = htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8');
        $tag = '<link rel="canonical" href="' . $escaped . '">';

        if (preg_match('/<link\s+[^>]*rel=["\']canonical["\'][^>]*>/i', $html)) {
            return (string) preg_replace('/<link\s+[^>]*rel=["\']canonical["\'][^>]*>/i', $tag, $html, 1);
        }

        return (string) preg_replace('/<\/head>/i', "    {$tag}\n</head>", $html, 1);
    }
}
