<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Crm\CrmAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ thương lái và nhân viên thương lái đang hoạt động mới dùng CRM (nhân viên thương lái chỉ khi
 * MARKET_WHOLESALE_STAFF bật).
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
                'phone' => $user instanceof User && $user->isWholesaleStaff() && ! CrmAccess::staffEnabled()
                    ? CrmAccess::STAFF_OFF
                    : 'Tài khoản này không dùng được CRM hoặc đã bị khóa.',
            ]);
        }

        return $next($request);
    }
}
