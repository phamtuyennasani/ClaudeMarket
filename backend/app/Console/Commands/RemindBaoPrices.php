<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class RemindBaoPrices extends Command
{
    protected $signature = 'market:remind-bao-prices';

    protected $description = 'Nhắc vựa về giá cho lái trong ngày đến hạn';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        if ($todos->reachedTime('bao_remind_time')) {
            // Ngày đến hạn tính theo giờ nghiệp vụ, dùng cùng tiêu chí thiếu giá với Tổng quan.
            foreach ($todos->baoDueToday()->with('stall')->lazyById(200) as $receipt) {
                $notifications->sendOnce($receipt, 'receipt.bao_price_reminder', true, 'Nhắc về giá cho lái',
                    $receipt->code.': hôm nay là hạn về giá cho lái. Hãy nhập đủ các dòng trước hết ngày.');
            }
        }

        return self::SUCCESS;
    }
}
