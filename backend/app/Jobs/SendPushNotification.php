<?php

namespace App\Jobs;

use App\Models\PushInstallation;
use App\Support\Push\FcmClient;
use App\Support\Push\PushOutcome;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Đẩy một thông báo tới mọi máy đã đăng ký của một người.
 *
 * Chạy sau khi đã trả lời yêu cầu (dispatchAfterResponse): người bấm Gửi trên CRM không phải chờ Google,
 * và không cần tiến trình hàng đợi chạy nền trên máy chủ. Gửi lỗi thì bỏ qua: thông báo đã nằm trong hộp thư,
 * app vẫn thấy khi mở. Máy có mã (FID) hết hiệu lực thì bị xóa khỏi danh sách nhận.
 */
class SendPushNotification
{
    use Dispatchable;

    /** Trạng thái quyền của máy còn nhận được thông báo. */
    public const ALLOWED = ['authorized', 'provisional'];

    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {}

    /**
     * @return array<int, PushOutcome> Kết quả theo từng máy, khóa là id của máy.
     */
    public function handle(FcmClient $fcm): array
    {
        // Thông báo nằm trong giao dịch bị hủy thì không còn trong hộp thư: không đẩy.
        $noticeId = $this->data['notification_id'] ?? null;

        if ($noticeId !== null && ! DatabaseNotification::query()->whereKey($noticeId)->exists()) {
            return [];
        }

        $devices = PushInstallation::query()
            ->where('user_id', $this->userId)
            ->whereNotNull('fid')
            ->whereIn('permission_status', self::ALLOWED)
            ->get(['id', 'fid']);

        if ($devices->isEmpty() || ! $fcm->configured()) {
            return [];
        }

        $fids = array_values($devices->map(fn (PushInstallation $device): string => (string) $device->fid)->all());
        $outcomes = $fcm->send($fids, $this->title, $this->body, $this->data);

        $result = [];

        foreach ($devices->values() as $i => $device) {
            $result[$device->id] = $outcomes[$i] ?? PushOutcome::Failed;
        }

        $gone = array_keys(array_filter($result, fn (PushOutcome $o): bool => $o === PushOutcome::InvalidToken));

        if ($gone !== []) {
            PushInstallation::query()->whereIn('id', $gone)->delete();
        }

        return $result;
    }
}
