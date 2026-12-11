<?php

namespace App\Notifications\Channels;

use App\Enums\UserRole;
use App\Jobs\SendPushNotification;
use App\Models\PushInstallation;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Support\Push\FcmClient;

/**
 * Kênh thông báo đẩy của {@see MarketNotification}: chỉ nhân viên sạp (người dùng app) có máy đã đăng ký.
 * Đầu mối đọc thông báo trên CRM nên không đẩy.
 */
class PushChannel
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function send(object $notifiable, MarketNotification $notification): void
    {
        if (! $notifiable instanceof User || $notifiable->role !== UserRole::StallStaff || ! $this->fcm->configured()) {
            return;
        }

        $hasDevice = PushInstallation::query()
            ->where('user_id', $notifiable->id)
            ->whereNotNull('fid')
            ->whereIn('permission_status', SendPushNotification::ALLOWED)
            ->exists();

        if (! $hasDevice) {
            return;
        }

        // App dùng notification_id để mở đúng thông báo trong hộp thư (đánh dấu đã đọc, mở chứng từ).
        SendPushNotification::dispatchAfterResponse($notifiable->id, $notification->title, $notification->body, [
            'notification_id' => (string) $notification->id,
            'kind' => $notification->kind,
        ]);
    }
}
