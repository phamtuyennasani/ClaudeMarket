<?php

namespace App\Listeners;

use App\Models\PushInstallation;
use App\Models\User;
use App\Support\Push\WebPush;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Thông báo đẩy của CRM đi theo người đang dùng trình duyệt: đăng xuất thì trình duyệt thôi nhận, và người
 * khác đăng nhập trên cùng trình duyệt (phiên của người trước đã hết hạn chứ chưa đăng xuất) thì không
 * thấy thông báo của người trước. Trình duyệt được nhận ra bằng cookie WebPush::COOKIE.
 */
class ReleaseBrowserPush
{
    public function handleLogin(Login $event): void
    {
        $installation = $this->installation($event->guard);

        if ($installation === null || ! $event->user instanceof User) {
            return;
        }

        PushInstallation::query()
            ->where('installation_id', $installation)
            ->where('platform', WebPush::PLATFORM)
            ->where('user_id', '!=', $event->user->id)
            ->delete();
    }

    public function handleLogout(Logout $event): void
    {
        $installation = $this->installation($event->guard);

        if ($installation === null) {
            return;
        }

        PushInstallation::query()
            ->where('installation_id', $installation)
            ->where('platform', WebPush::PLATFORM)
            ->delete();
    }

    private function installation(string $guard): ?string
    {
        if ($guard !== 'web') {
            return null;
        }

        $value = request()->cookie(WebPush::COOKIE);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
