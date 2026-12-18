<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\EnsureChatbotEnabled;
use App\Http\Middleware\EnsureCrmAccess;
use App\Http\Middleware\EnsureCrmUser;
use App\Http\Middleware\EnsureWholesaleStaffEnabled;
use App\Http\Middleware\GuestFloodGuard;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleWebPages;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Mỗi phiên CRM giữ dấu của mật khẩu lúc đăng nhập. Đổi mật khẩu thì các phiên khác (máy
        // khác, cookie bị lộ) không còn khớp và bị đăng xuất ở lần bấm kế tiếp; phiên đang đổi
        // được AccountController ghi dấu mới nên vẫn dùng tiếp.
        $middleware->authenticateSessions();

        // Header bảo vệ trình duyệt cho mọi câu trả lời.
        $middleware->append(SecurityHeaders::class);

        // Lệnh không kèm phiên đăng nhập hay token: đếm theo địa chỉ mạng trước khi mở phiên.
        $middleware->append(GuestFloodGuard::class);

        // Giới hạn tần suất chung (khai ở AppServiceProvider). Với API, throttle chạy sau bước
        // xác thực nên đã đăng nhập thì tính theo tài khoản, chưa thì theo địa chỉ mạng.
        // Địa chỉ mạng thật sau Cloudflare hay proxy: đặt TRUSTED_PROXIES (config/trustedproxy.php).
        $middleware->throttleApi('api');

        // Header Link gợi ý trình duyệt tải trước font và tệp JS của trang. Để nguyên thì nó liệt kê
        // mọi tệp Vite tách ra, trang nhiều tệp (/catalog/staff hơn 20 tệp, Link hơn 3KB) làm tổng
        // header vượt bộ đệm 4KB mặc định của nginx và bị trả 502. Thẻ <link rel="modulepreload">
        // trong HTML vẫn tải đủ các tệp còn lại, nên chỉ giữ vài tệp đầu trong header.
        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::using(8),
            ThrottleWebPages::class,
        ]);

        // Trang CRM: giới hạn chạy trước bước xác thực, để người chưa đăng nhập gọi dồn dập vào
        // trang bên trong cũng bị chặn (xem ThrottleWebPages).
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ThrottleWebPages::class);

        $middleware->alias([
            'crm' => EnsureCrmUser::class,
            'crm.can' => EnsureCrmAccess::class,
            'crm.staff' => EnsureWholesaleStaffEnabled::class,
            'crm.chatbot' => EnsureChatbotEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Lỗi nghiệp vụ (sai mật khẩu, hết hàng, phiếu đã đóng...) là câu trả lời bình thường cho
        // người dùng, không ghi vào log: mỗi lần ghi kèm cả vết gọi hàm, ai chưa đăng nhập cũng
        // gửi sai mật khẩu liên tục được để làm đầy ổ đĩa.
        $exceptions->dontReport(DomainException::class);

        // Lỗi thật lặp lại dồn dập: mỗi loại ghi tối đa 60 lần một phút, đủ để dò mà log không phình.
        $exceptions->throttle(fn (Throwable $e): Limit => Limit::perMinute(60));

        // Trang để lâu tới lúc phiên bị dọn (market:prune-sessions bỏ phiên của khách sau 30 phút)
        // thì lần gửi form kế tiếp sai mã chống giả mạo (419). Thay vì trang lỗi, quay lại đúng
        // trang đó kèm câu báo: trang tải lại với mã mới, người dùng bấm gửi lần nữa là được.
        //
        // Trang lỗi 403, 404, 429, 500 là Blade tự đứng một mình (resources/views/errors). Bấm chuyển
        // trang trong CRM (lệnh Inertia GET) mà nhận trang HTML thì Inertia chỉ hiện nó trong khung nổi,
        // nên báo trình duyệt tải lại cả trang để hiện đúng trang lỗi. Máy phát triển (APP_DEBUG) vẫn
        // thấy lỗi 500 chi tiết trong khung nổi.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            $status = $response->getStatusCode();
            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            if ($status === 419) {
                return back(303)->with('error', 'Trang để lâu nên đã hết hạn. Hãy thử lại.');
            }

            $hasPage = in_array($status, [403, 404, 429], true) || ($status >= 500 && ! config('app.debug'));
            if ($hasPage && $request->header('X-Inertia') && $request->isMethod('GET')) {
                return Inertia::location($request->fullUrl());
            }

            return $response;
        });
    })->create()
    // Thư mục công khai là public_html, khớp với web root của shared hosting.
    ->usePublicPath(dirname(__DIR__).'/public_html');
