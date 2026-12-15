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
        // Cùng danh sách với mục "Vựa chưa chốt ca" ở Tổng quan; mỗi ca chỉ báo một lần.
        foreach ($todos->dueShifts('close_alert_time')->with('stall')->lazyById(200) as $shift) {
            $notifications->sendOnce($shift, 'shift.close_alert', false, 'Vựa chưa chốt ca',
                $shift->stall->name.': ca ngày '.$shift->work_date->format('d/m').' chưa được chốt.');
        }

        return self::SUCCESS;
    }
}
