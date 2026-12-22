<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class RemindShiftClose extends Command
{
    protected $signature = 'market:remind-shift-close';

    protected $description = 'Nhắc vựa chốt ca đã đến hạn và có giao dịch';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        // Ca hôm qua được nhắc từ giờ nhắc chốt ca của hôm nay. Vẫn chưa chốt thì tới giờ đó mỗi ngày nhắc lại một lần:
        // ca quên chốt gom luôn doanh thu của các ngày sau vào ngày của nó.
        $repeatNow = $todos->reachedTime('close_remind_time');

        foreach ($todos->dueShifts('close_remind_time')->with('stall')->lazyById(200) as $shift) {
            $late = $shift->lateDays();

            $notifications->sendDaily($shift, 'shift.close_reminder', true, 'Nhắc chốt ca',
                $shift->stall->name.': '.lcfirst($shift->label()).' chưa chốt'
                    .($late > 0 ? ', đã trễ '.$late.' ngày. Đơn bán các ngày sau vẫn đang tính vào ca này' : '')
                    .'. Hãy kiểm tồn và chốt ca.', $repeatNow);
        }

        return self::SUCCESS;
    }
}
