<?php

use App\Http\Middleware\EnsureCrmAccess;
use App\Http\Middleware\EnsureCrmUser;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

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

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'crm' => EnsureCrmUser::class,
            'crm.can' => EnsureCrmAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create()
    // Thư mục công khai là public_html, khớp với web root của shared hosting.
    ->usePublicPath(dirname(__DIR__).'/public_html');
