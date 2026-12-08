<?php

namespace App\Console\Commands;

use App\Services\Crm\ScheduledNotificationService;
use App\Services\Crm\TodoService;
use Illuminate\Console\Command;

class RemindBaoPrices extends Command
{
    protected $signature = 'market:remind-bao-prices';

    protected $description = 'Nhắc sạp nhập giá báo trong ngày đến hạn';

    public function handle(TodoService $todos, ScheduledNotificationService $notifications): int
    {
        if ($todos->reachedTime('bao_remind_time')) {
            // Ngày đến hạn tính theo giờ nghiệp vụ, dùng cùng tiêu chí thiếu giá với Tổng quan.
            foreach ($todos->baoDueToday()->with('stall')->lazyById(200) as $receipt) {
                $notifications->sendOnce($receipt, 'receipt.bao_price_reminder', true, 'Nhắc nhập giá báo',
                    $receipt->code.': hôm nay là hạn nhập giá báo. Hãy nhập đủ các dòng trước hết ngày.');
            }
        }

        return self::SUCCESS;
    }
}
