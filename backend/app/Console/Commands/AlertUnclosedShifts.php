<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class AlertUnclosedShifts extends Command
{
    protected $signature = 'market:alert-unclosed-shifts';

    protected $description = 'Báo thương lái các vựa chưa chốt ca';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        // Cùng danh sách với mục "Vựa chưa chốt ca" ở Tổng quan; tới giờ báo mỗi ngày báo lại một lần cho tới khi chốt.
        $repeatNow = $todos->reachedTime('close_alert_time');

        foreach ($todos->dueShifts('close_alert_time')->with('stall')->lazyById(200) as $shift) {
            $late = $shift->lateDays();

            $notifications->sendDaily($shift, 'shift.close_alert', false, 'Vựa chưa chốt ca',
                $shift->stall->name.': '.lcfirst($shift->label()).' chưa được chốt'
                    .($late > 0 ? ', đã trễ '.$late.' ngày. Doanh thu các ngày sau đang dồn vào ca này' : '').'.', $repeatNow);
        }

        return self::SUCCESS;
    }
}
