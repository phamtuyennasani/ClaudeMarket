<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header bảo vệ trình duyệt cho mọi câu trả lời của Laravel (CRM, API, tệp chứng từ).
 * Tệp tĩnh trong public_html do máy chủ web trả thì lấy header ở public_html/.htaccess.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        // Không cho trang khác nhúng CRM vào khung để lừa bấm (clickjacking).
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'", false);
        // Trình duyệt không tự đoán lại loại tệp: ảnh tải lên không bị chạy như trang hay mã.
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Chỉ khi đang chạy https: báo trình duyệt từ nay luôn dùng https cho tên miền này.
        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
