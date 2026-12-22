<?php

namespace App\Services\Crm;

use App\Models\Receipt;
use App\Models\Shift;
use App\Services\Notifier;
use App\Support\MarketTime;
use Illuminate\Support\Facades\DB;

class ScheduledNotificationService
{
    /** Đánh dấu và gửi trong cùng giao dịch: gửi lỗi thì lần chạy sau được thử lại. */
    public function sendOnce(Receipt|Shift $subject, string $kind, bool $toStall, string $title, string $body): void
    {
        DB::transaction(function () use ($subject, $kind, $toStall, $title, $body) {
            if ($this->markFirst($subject, $kind)) {
                $this->deliver($subject, $kind, $toStall, $title, $body);
            }
        });
    }

    /**
     * Như {@see self::sendOnce()}, rồi gửi lại mỗi ngày lịch một lần chừng nào nơi gọi còn đưa $subject vào.
     *
     * @param  bool  $repeatNow  Đã tới giờ nhắc lại của hôm nay chưa; lần gửi đầu không xét giờ này.
     */
    public function sendDaily(Receipt|Shift $subject, string $kind, bool $toStall, string $title, string $body, bool $repeatNow): void
    {
        DB::transaction(function () use ($subject, $kind, $toStall, $title, $body, $repeatNow) {
            if ($this->markFirst($subject, $kind) || ($repeatNow && $this->markAgainToday($subject, $kind))) {
                $this->deliver($subject, $kind, $toStall, $title, $body);
            }
        });
    }

    private function markFirst(Receipt|Shift $subject, string $kind): bool
    {
        return DB::table('market_notification_dispatches')->insertOrIgnore([
            ...self::key($subject, $kind),
            'sent_at' => now(),
        ]) > 0;
    }

    /** Lần gửi gần nhất từ hôm qua trở về trước thì ghi lại giờ gửi; hôm nay gửi rồi thì thôi, kể cả khi hai lệnh chạy cùng lúc. */
    private function markAgainToday(Receipt|Shift $subject, string $kind): bool
    {
        return DB::table('market_notification_dispatches')
            ->where(self::key($subject, $kind))
            ->where('sent_at', '<', MarketTime::today()->utc())
            ->update(['sent_at' => now()]) > 0;
    }

    /** @return array{kind: string, subject_type: string, subject_id: int} */
    private static function key(Receipt|Shift $subject, string $kind): array
    {
        return [
            'kind' => $kind,
            'subject_type' => $subject instanceof Receipt ? 'receipt' : 'shift',
            'subject_id' => $subject->id,
        ];
    }

    private function deliver(Receipt|Shift $subject, string $kind, bool $toStall, string $title, string $body): void
    {
        $data = [$subject instanceof Receipt ? 'receipt_id' : 'shift_id' => $subject->id];

        if ($toStall) {
            Notifier::stall($subject->stall_id, $kind, $title, $body, $data);
        } else {
            Notifier::wholesaler($subject->stall_id, $kind, $title, $body, $data);
        }
    }
}
