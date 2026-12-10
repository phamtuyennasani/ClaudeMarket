<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use App\Http\Controllers\Api\V1\AuthController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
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
        $this->extendRememberedSession($user);

        return $next($request);
    }

    /**
     * Phiên ghi nhớ hết hạn sau `market.remember_days` ngày không dùng. Mỗi lần dùng thì lùi hạn
     * ra; chỉ ghi khi hạn đã ngắn đi hơn một ngày, để không phải ghi cơ sở dữ liệu ở mọi lệnh.
     * Máy bị mất hoặc nhân viên nghỉ mà không ai thu hồi thì phiên tự hết sau chừng đó ngày.
     */
    private function extendRememberedSession(User $user): void
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! in_array(AuthController::REMEMBER, $token->abilities ?? [], true)) {
            return;
        }

        $target = AuthController::expiry(true);

        if ($token->expires_at === null || $token->expires_at->lt($target->subDay())) {
            $token->forceFill(['expires_at' => $target])->save();
        }
    }
}
