<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Giới hạn tần suất "web" của trang CRM, đặt chạy TRƯỚC bước kiểm đăng nhập.
 *
 * Laravel luôn xếp ThrottleRequests sau bước xác thực. Với trang CRM, người chưa đăng nhập gọi
 * trang bên trong thì bị chuyển về /login trước khi tới lớp giới hạn, nên gọi dồn dập không bao
 * giờ bị chặn. Lớp bọc này không nằm trong thứ tự mặc định đó; bootstrap/app.php xếp nó ngay
 * trước bước xác thực. Phiên đã mở từ trước nên `$request->user()` vẫn biết ai đang đăng nhập:
 * đã đăng nhập thì tính theo tài khoản, chưa thì theo địa chỉ mạng.
 */
class ThrottleWebPages
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, 'web');
    }
}
