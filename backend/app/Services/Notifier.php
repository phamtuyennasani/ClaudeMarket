<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Services\Crm\CrmAccess;
use Illuminate\Support\Facades\Notification;

/**
 * Gửi thông báo nghiệp vụ vào hộp thư trên máy chủ: sạp đọc trên app, đầu mối đọc trên CRM.
 */
final class Notifier
{
    /**
     * Gửi tới chủ đầu mối và các nhân viên đầu mối có sạp này trong phạm vi.
     *
     * @param  array<string, mixed>  $data
     */
    public static function wholesaler(int $stallId, string $kind, string $title, string $body, array $data = []): void
    {
        $users = User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::WholesaleStaff])
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $user): bool => CrmAccess::inScope($user, $stallId));

        Notification::send($users, new MarketNotification($kind, $title, $body, ['stall_id' => $stallId] + $data));
    }

    /**
     * Gửi tới mọi nhân viên đang hoạt động của một sạp. Trả về số người nhận.
     *
     * @param  array<string, mixed>  $data
     */
    public static function stall(int $stallId, string $kind, string $title, string $body, array $data = []): int
    {
        $users = User::query()
            ->where('role', UserRole::StallStaff)
            ->where('stall_id', $stallId)
            ->where('is_active', true)
            ->get();

        Notification::send($users, new MarketNotification($kind, $title, $body, ['stall_id' => $stallId] + $data));

        return $users->count();
    }
}
