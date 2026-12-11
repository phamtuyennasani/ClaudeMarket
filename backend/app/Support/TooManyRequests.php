<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Câu trả lời 429 khi gửi quá nhanh, dùng chung cho mọi lớp giới hạn tần suất.
 * API và lệnh chờ JSON nhận cùng dạng lỗi nghiệp vụ để app hiện thẳng; trang CRM nhận một dòng chữ.
 */
final class TooManyRequests
{
    /** @param  array<string, int|string>  $headers */
    public static function response(Request $request, int $seconds, array $headers = []): Response
    {
        $seconds = max(1, $seconds);
        $headers = ['Retry-After' => $seconds] + $headers;
        $message = sprintf('Gửi quá nhiều yêu cầu. Chờ %d giây rồi thử lại.', $seconds);

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'code' => 'TOO_MANY_REQUESTS',
                'meta' => ['retry_after' => $seconds],
            ], 429, $headers);
        }

        return response($message, 429, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
