<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ chủ đầu mối và nhân viên đầu mối đang hoạt động mới dùng CRM.
 * Tài khoản bị khóa giữa chừng thì bị đăng xuất ở lần bấm kế tiếp.
 */
class EnsureCrmUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->is_active || ! $user->usesCrm()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'phone' => 'Tài khoản này không dùng được CRM hoặc đã bị khóa.',
            ]);
        }

        return $next($request);
    }
}
