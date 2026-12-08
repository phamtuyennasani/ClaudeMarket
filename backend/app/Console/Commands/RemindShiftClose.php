<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class RemindShiftClose extends Command
{
    protected $signature = 'market:remind-shift-close';

    protected $description = 'Nhắc sạp chốt ca đã đến hạn và có giao dịch';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        // Mỗi ca chỉ nhắc một lần: ca hôm qua được nhắc từ giờ nhắc chốt ca của hôm nay.
        foreach ($todos->dueShifts('close_remind_time')->with('stall')->lazyById(200) as $shift) {
            $notifications->sendOnce($shift, 'shift.close_reminder', true, 'Nhắc chốt ca',
                $shift->stall->name.': ca ngày '.$shift->work_date->format('d/m').' chưa chốt. Hãy kiểm tồn và chốt ca.');
        }

        return self::SUCCESS;
    }
}
