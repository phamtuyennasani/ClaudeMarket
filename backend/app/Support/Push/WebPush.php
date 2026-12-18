<?php

namespace App\Support\Push;

/**
 * Thông báo đẩy tới trình duyệt của người dùng CRM (Web Push qua Firebase).
 *
 * Trình duyệt đăng ký với Firebase bằng cấu hình "Web app" của dự án (các biến FCM_WEB_* trong .env),
 * nhận về Firebase Installation ID rồi gửi lên máy chủ như app vựa. Thiếu cấu hình thì CRM không hiện
 * nút bật thông báo, mọi thứ khác chạy như cũ.
 */
final class WebPush
{
    /** Nền tảng ghi ở push_installations cho trình duyệt. */
    public const PLATFORM = 'web';

    /**
     * Cookie giữ mã cài đặt của trình duyệt này, để máy chủ gỡ đăng ký khi đăng xuất hoặc khi người khác
     * đăng nhập trên cùng trình duyệt (xem App\Listeners\ReleaseBrowserPush).
     */
    public const COOKIE = 'crm_push_device';

    /** Cookie sống một năm; mỗi lần mở CRM trình duyệt đăng ký lại nên hạn được lùi. */
    public const COOKIE_MINUTES = 525600;

    /**
     * Cấu hình giao cho trình duyệt để đăng ký với Firebase, hoặc null khi máy chủ chưa cài đủ.
     * Các giá trị này vốn công khai (Firebase thiết kế để nằm trong mã trang web), không phải khóa bí mật.
     *
     * @return array{apiKey: string, projectId: string, messagingSenderId: string, appId: string, vapidKey: string|null}|null
     */
    public static function config(): ?array
    {
        $projectId = app(FcmClient::class)->projectId();
        $apiKey = self::value('api_key');
        $appId = self::value('app_id');
        $senderId = self::value('sender_id');

        if ($projectId === null || $apiKey === null || $appId === null || $senderId === null) {
            return null;
        }

        return [
            'apiKey' => $apiKey,
            'projectId' => $projectId,
            'messagingSenderId' => $senderId,
            'appId' => $appId,
            // Để trống thì Firebase dùng khóa Web Push mặc định của họ.
            'vapidKey' => self::value('vapid_key'),
        ];
    }

    public static function enabled(): bool
    {
        return self::config() !== null;
    }

    /**
     * Trang CRM cần mở khi bấm vào thông báo đẩy: đường dẫn đánh dấu đã đọc rồi chuyển tới chứng từ.
     * Đường dẫn tương đối, service worker tự ghép với địa chỉ của CRM.
     */
    public static function openPath(?string $notificationId): string
    {
        return $notificationId === null ? '/notifications' : "/notifications/{$notificationId}/open";
    }

    /**
     * Trang của chứng từ mà thông báo nhắc tới; không có thì về trang Thông báo.
     * Phải khớp với notificationTarget() trong resources/js/lib/notifications.ts (bấm ở chuông CRM).
     *
     * @param  array<string, mixed>  $data
     */
    public static function target(string $kind, array $data): string
    {
        $id = fn (string $key): ?int => is_numeric($data[$key] ?? null) && (int) $data[$key] > 0 ? (int) $data[$key] : null;

        if ($kind === 'mam.digest' && $id('schedule_id') !== null) {
            return '/?mam_schedule='.$id('schedule_id');
        }
        // Có bản app vựa mới: mở trang Thông báo kèm bảng tải app trên thanh trên (shell/AppDownload.vue).
        if ($kind === 'app.release') {
            return '/notifications?app_release=1';
        }
        if ($id('receipt_id') !== null) {
            return '/receipts/'.$id('receipt_id');
        }

        // Vựa vừa chốt ca: mở thẳng ca đó để nhận tiền và xác nhận.
        if ($kind === 'shift.closed' && $id('shift_id') !== null) {
            return '/shifts/'.$id('shift_id');
        }

        if (str_starts_with($kind, 'shift.')) {
            return $id('stall_id') !== null ? '/shifts?stall_id='.$id('stall_id') : '/shifts';
        }

        return '/notifications';
    }

    private static function value(string $key): ?string
    {
        $value = trim((string) config("services.fcm.web.{$key}"));

        return $value === '' ? null : $value;
    }
}
