<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Thông báo nghiệp vụ lưu trong hộp thư trên máy chủ, dùng chung cho app và CRM.
 * Nội dung push ra màn khóa không lấy từ đây: push chỉ báo "có thông báo mới".
 */
class MarketNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $data  Dữ liệu để app mở đúng chứng từ, ví dụ receipt_id.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $this->data,
        ];
    }
}
