<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class AlertOverdueBaoPrices extends Command
{
    protected $signature = 'market:alert-overdue-bao-prices';

    protected $description = 'Báo thương lái phiếu quá hạn chưa đủ giá cho lái';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        if ($todos->reachedTime('bao_remind_time')) {
            foreach ($todos->receiptQuery('bao_overdue')->with('stall')->lazyById(200) as $receipt) {
                $notifications->sendOnce($receipt, 'receipt.bao_price_overdue', false, 'Phiếu quá hạn giá cho lái',
                    $receipt->code.', '.$receipt->stall->name.': đã quá hạn mà còn dòng chưa có giá cho lái.');
            }
        }

        return self::SUCCESS;
    }
}
