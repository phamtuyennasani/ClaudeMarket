<?php

namespace App\Notifications\Channels;

use App\Enums\UserRole;
use App\Jobs\SendPushNotification;
use App\Models\PushInstallation;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Support\Push\FcmClient;
use App\Support\Push\WebPush;

/**
 * Kênh thông báo đẩy của {@see MarketNotification}, tới các máy đã đăng ký của người nhận:
 * nhân viên vựa nhận trên app, người dùng CRM (chủ và nhân viên thương lái) nhận trên trình duyệt đã bật thông báo.
 */
class PushChannel
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function send(object $notifiable, MarketNotification $notification): void
    {
        if (! $notifiable instanceof User || ! $this->fcm->configured()) {
            return;
        }

        $usesCrm = $notifiable->usesCrm();

        if ($notifiable->role !== UserRole::StallStaff && ! $usesCrm) {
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
        $data = [
            'notification_id' => (string) $notification->id,
            'kind' => $notification->kind,
        ];

        if ($usesCrm) {
            // Service worker của CRM mở đường dẫn này khi người dùng bấm vào thông báo.
            $data['url'] = WebPush::openPath((string) $notification->id);
        }

        SendPushNotification::dispatchAfterResponse($notifiable->id, $notification->title, $notification->body, $data);
    }
}
