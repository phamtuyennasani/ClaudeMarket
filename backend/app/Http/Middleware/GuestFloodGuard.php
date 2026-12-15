<?php

namespace App\Http\Middleware;

use App\Support\TooManyRequests;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn một địa chỉ mạng gọi dồn dập mà không kèm phiên đăng nhập hay token.
 *
 * Giới hạn "api" và "web" chạy sau bước mở phiên và xác thực, nên lệnh không kèm gì vẫn làm máy
 * chủ mở một phiên mới (thêm một dòng ở bảng sessions) rồi mới bị từ chối: gọi dồn dập thì bảng
 * phình mãi. Lớp này chạy trước mọi thứ đó, chỉ đếm lệnh chưa mang dấu đăng nhập:
 *
 * - API: lệnh không có header `Authorization: Bearer`. Lệnh có token đi tiếp, token sai thì
 *   Sanctum từ chối bằng một câu truy vấn, không mở phiên.
 * - Trang CRM: lệnh không có cookie phiên do chính máy chủ này cấp. Cookie tự bịa không giải mã
 *   được nên vẫn bị đếm; cookie thật dùng lại thì không tạo thêm phiên nào.
 *
 * - Webhook (`api/webhooks/*`): bên gọi xác thực bằng khóa riêng, không có token hay phiên, và gọi
 *   từ vài địa chỉ cố định cho mọi giao dịch. Lớp này bỏ qua; route có giới hạn riêng và không mở phiên.
 *
 * Người dùng thật chỉ gọi kiểu này vài lần (mở trang đăng nhập, gửi đăng nhập ở app), còn người
 * đã đăng nhập sau cùng một địa chỉ mạng không bị đếm, nên nhiều máy chung một mạng không chặn nhau.
 */
class GuestFloodGuard
{
    public const MAX_PER_MINUTE = 120;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/webhooks/*') || $this->carriesLogin($request)) {
            return $next($request);
        }

        $key = 'guest-flood:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            return TooManyRequests::response($request, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }

    private function carriesLogin(Request $request): bool
    {
        // Đã có người dùng từ lớp ngoài (bộ test dùng actingAs).
        if (Auth::hasUser()) {
            return true;
        }

        if ($request->is('api/*')) {
            return $request->bearerToken() !== null;
        }

        $name = (string) config('session.cookie');
        $cookie = $request->cookies->get($name);

        return is_string($cookie) && $cookie !== '' && $this->issuedHere($name, $cookie);
    }

    /** Cookie phiên có đúng do máy chủ này mã hóa không (cùng cách kiểm của EncryptCookies). */
    private function issuedHere(string $name, string $cookie): bool
    {
        try {
            /** @var Encrypter $encrypter */
            $encrypter = app('encrypter');
            $value = $encrypter->decrypt($cookie, false);
        } catch (DecryptException) {
            return false;
        }

        return is_string($value) && CookieValuePrefix::validate($name, $value, $encrypter->getAllKeys()) !== null;
    }
}
