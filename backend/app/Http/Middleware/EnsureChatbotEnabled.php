<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mọi đường dẫn của chatbot Mầm chỉ mở khi công tắc MARKET_CHATBOT bật (config market.report_assistant).
 * Tắt thì trả 404 như đường dẫn không có, kể cả lịch sử, thư viện, lịch báo cáo và tải Excel của Mầm.
 */
class EnsureChatbotEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('market.report_assistant'), 404);

        return $next($request);
    }
}
