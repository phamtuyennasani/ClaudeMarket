<?php

use App\Support\MarketTime;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tự kiểm giờ trong lệnh để cài đặt thay đổi có hiệu lực mà không phải sửa lịch.
foreach (['market:remind-shift-close', 'market:alert-unclosed-shifts', 'market:remind-bao-prices', 'market:alert-overdue-bao-prices'] as $command) {
    Schedule::command($command)->everyMinute()->withoutOverlapping();
}
Schedule::command('market:prune-receipt-media')->dailyAt('02:00')->timezone(MarketTime::tz())->withoutOverlapping();
