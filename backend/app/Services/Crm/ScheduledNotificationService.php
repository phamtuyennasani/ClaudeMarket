<?php

namespace App\Services\Crm;

use App\Models\Receipt;
use App\Models\Shift;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;

class ScheduledNotificationService
{
    /** Đánh dấu và gửi trong cùng giao dịch: gửi lỗi thì lần chạy sau được thử lại. */
    public function sendOnce(Receipt|Shift $subject, string $kind, bool $toStall, string $title, string $body): void
    {
        DB::transaction(function () use ($subject, $kind, $toStall, $title, $body) {
            $isReceipt = $subject instanceof Receipt;
            $inserted = DB::table('market_notification_dispatches')->insertOrIgnore([
                'kind' => $kind,
                'subject_type' => $isReceipt ? 'receipt' : 'shift',
                'subject_id' => $subject->id,
                'sent_at' => now(),
            ]);
            if ($inserted === 0) {
                return;
            }
            $data = [$isReceipt ? 'receipt_id' : 'shift_id' => $subject->id];
            if ($toStall) {
                Notifier::stall($subject->stall_id, $kind, $title, $body, $data);
            } else {
                Notifier::wholesaler($subject->stall_id, $kind, $title, $body, $data);
            }
        });
    }
}
