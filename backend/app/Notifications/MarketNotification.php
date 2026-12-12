<?php

namespace App\Notifications;

use App\Notifications\Channels\PushChannel;
use Illuminate\Notifications\Notification;

/**
 * Thông báo nghiệp vụ lưu trong hộp thư trên máy chủ, dùng chung cho app và CRM.
 * Người nhận còn thấy thông báo đẩy (tiêu đề và nội dung như trong hộp thư) trên máy đã đăng ký: nhân viên sạp
 * trên app, người dùng CRM trên trình duyệt đã bật thông báo, xem {@see PushChannel}.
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
        // Lưu vào hộp thư trước, để app mở được thông báo ngay khi bấm vào thông báo đẩy.
        return ['database', PushChannel::class];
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
