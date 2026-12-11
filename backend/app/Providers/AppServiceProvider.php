<?php

namespace App\Providers;

use App\Support\Push\FcmClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Một bản cho cả lần chạy: tệp khóa đọc một lần, mã truy cập giữ trong cache.
        $this->app->singleton(FcmClient::class, fn (): FcmClient => new FcmClient(config('services.fcm.credentials')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Luật mật khẩu chung cho CRM và app sạp, giống nhau ở mọi môi trường: ít nhất 8 ký tự,
        // có cả chữ và số. Nhờ vậy mật khẩu toàn số (12345678, chính số điện thoại) không qua.
        // Mọi chỗ đặt mật khẩu mới dùng Password::defaults(), không tự khai luật riêng.
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());
    }
}
