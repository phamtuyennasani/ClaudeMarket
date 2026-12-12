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
     * Loại thông báo thuộc chức năng nào của CRM, theo phần trước dấu chấm của `kind`.
     * Người không xem được chức năng đó thì không nhận thông báo về nó.
     *
     * @var array<string, string>
     */
    private const FEATURE_OF_KIND = ['receipt' => 'receipts', 'shift' => 'shifts'];

    /**
     * Gửi tới chủ đầu mối và các nhân viên đầu mối có sạp này trong phạm vi và xem được chức năng liên quan.
     *
     * @param  array<string, mixed>  $data
     */
    public static function wholesaler(int $stallId, string $kind, string $title, string $body, array $data = []): void
    {
        $feature = self::FEATURE_OF_KIND[explode('.', $kind)[0]] ?? null;

        $users = User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::WholesaleStaff])
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $user): bool => $user->usesCrm()
                && CrmAccess::inScope($user, $stallId)
                && ($feature === null || CrmAccess::canView($user, $feature)));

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
