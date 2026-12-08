<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App của sạp chỉ dành cho nhân viên sạp đang hoạt động và đã được gán một sạp.
 * Sạp lấy từ tài khoản trên máy chủ, app không tự chọn sạp khác.
 */
class EnsureStallStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->is_active) {
            throw DomainException::forbidden('Tài khoản đã bị khóa. Hãy báo chủ đầu mối.', 'ACCOUNT_LOCKED');
        }

        $stall = $user->isStallStaff() ? $user->stall : null;

        if ($stall === null || ! $stall->is_active) {
            throw DomainException::forbidden('Tài khoản chưa được gán vào sạp đang hoạt động.', 'NO_STALL');
        }

        $request->attributes->set('stall', $stall);

        return $next($request);
    }
}
