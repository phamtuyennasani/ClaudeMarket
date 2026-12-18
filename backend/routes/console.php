<?php

use App\Models\IdempotencyKey;
use App\Models\MamConversation;
use App\Services\Crm\AssistantHistory;
use App\Support\MarketTime;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tự kiểm giờ trong lệnh để cài đặt thay đổi có hiệu lực mà không phải sửa lịch.
foreach (['market:remind-shift-close', 'market:alert-unclosed-shifts', 'market:remind-bao-prices', 'market:alert-overdue-bao-prices'] as $command) {
    Schedule::command($command)->everyMinute()->withoutOverlapping();
}
Schedule::command('market:prune-receipt-media')->dailyAt('02:00')->timezone(MarketTime::tz())->withoutOverlapping();

// Dọn bảng phình theo thời gian: mã chống gửi trùng cũ và token đăng nhập app đã hết hạn.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->dailyAt('02:30')->timezone(MarketTime::tz())->withoutOverlapping();
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('02:40')->timezone(MarketTime::tz())->withoutOverlapping();
// Bộ đếm giới hạn tần suất để lại mục cache hết hạn (dòng trong cơ sở dữ liệu hoặc tệp trong
// storage, theo từng địa chỉ mạng): dọn mỗi giờ.
Schedule::command('market:prune-cache')->hourly()->withoutOverlapping();
// Phiên hết hạn và phiên của khách chưa đăng nhập để lâu (tệp trong storage hoặc dòng trong bảng sessions).
Schedule::command('market:prune-sessions')->everyTenMinutes()->withoutOverlapping();

Schedule::call(static fn () => MamConversation::query()->where('updated_at', '<', now()->subDays(AssistantHistory::DAYS))->delete())
    ->name('mam:prune-history')->dailyAt('02:45')->timezone(MarketTime::tz())->withoutOverlapping();

// GitHub Actions vừa chép bản APK app vựa mới lên thì báo thương lái; mỗi số bản dựng báo một lần.
Schedule::command('market:announce-app-release')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('mam:deliver')->everyMinute()->withoutOverlapping(10);
// Thẻ hiểu biết của Mầm được tính lại sau giờ bán, từ lịch sử 60 ngày.
Schedule::command('mam:cards')->dailyAt('03:10')->timezone(MarketTime::tz())->withoutOverlapping();
Schedule::call(static fn () => DB::table('mam_usage')->where('day', '<', MarketTime::today()->subDays(29)->toDateString())->delete())
    ->name('mam:prune-usage')->dailyAt('02:50')->timezone(MarketTime::tz())->withoutOverlapping();

Schedule::call(static fn () => DB::table('mam_decisions')->where('created_at', '<', now()->subDays(90))->delete())
    ->name('mam:prune-decisions')->dailyAt('02:55')->timezone(MarketTime::tz())->withoutOverlapping();
