<?php

namespace App\Services;

use App\Models\PushInstallation;
use App\Models\User;
use App\Support\Push\WebPush;

/**
 * Sổ các máy nhận thông báo đẩy của một tài khoản: app sạp (Android, iOS) và trình duyệt của người dùng CRM.
 */
final class PushInstallations
{
    /** Số máy nhận thông báo tối đa của một tài khoản. */
    public const MAX_PER_USER = 10;

    /**
     * Ghi hoặc cập nhật một máy. Máy đang gắn với người khác (đổi tài khoản trên cùng máy) thì chuyển sang người này.
     *
     * @param  string  $installationId  Mã cài đặt (UUID) máy tự tạo một lần.
     * @param  string|null  $fid  Firebase Installation ID; null khi máy chưa có hoặc mã đã hết hiệu lực.
     * @param  int|null  $tokenId  Token đăng nhập của app trên máy đó; trình duyệt thì không có.
     */
    public static function register(
        User $user,
        string $installationId,
        string $platform,
        ?string $fid,
        string $permissionStatus,
        ?int $tokenId = null,
    ): PushInstallation {
        // Mỗi tài khoản giữ tối đa MAX_PER_USER máy nhận thông báo, bỏ máy lâu không thấy nhất.
        // Không giới hạn thì một tài khoản bị lộ đăng ký được vô số mã máy giả, mỗi thông báo
        // sau đó phải gửi tới từng mã một.
        $stale = PushInstallation::query()
            ->where('user_id', $user->id)
            ->where('installation_id', '!=', $installationId)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->offset(self::MAX_PER_USER - 1)
            ->limit(1000)
            ->pluck('id');

        if ($stale->isNotEmpty()) {
            PushInstallation::query()->whereKey($stale->all())->delete();
        }

        return PushInstallation::query()->updateOrCreate(
            ['installation_id' => $installationId],
            [
                'user_id' => $user->id,
                'token_id' => $tokenId,
                'platform' => $platform,
                'fid' => $fid,
                'permission_status' => $permissionStatus,
                'last_seen_at' => now(),
            ],
        );
    }

    /** Gỡ một máy của chính người này. */
    public static function remove(User $user, string $installationId): void
    {
        PushInstallation::query()
            ->where('installation_id', $installationId)
            ->where('user_id', $user->id)
            ->delete();
    }

    /**
     * Gỡ các trình duyệt khác của người này (đổi mật khẩu ở CRM: phiên ở máy khác bị đăng xuất thì cũng thôi nhận
     * thông báo đẩy). Trình duyệt đang dùng, nhận ra bằng mã cài đặt trong cookie, được giữ lại.
     */
    public static function removeOtherBrowsers(User $user, ?string $keepInstallationId): void
    {
        PushInstallation::query()
            ->where('user_id', $user->id)
            ->where('platform', WebPush::PLATFORM)
            ->when($keepInstallationId !== null, fn ($q) => $q->where('installation_id', '!=', $keepInstallationId))
            ->delete();
    }
}
