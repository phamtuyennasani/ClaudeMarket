<?php

namespace App\Providers;

use App\Support\Push\FcmClient;
use App\Support\SepayWebhook;
use App\Support\TooManyRequests;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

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
        $this->forceDebugOffInProduction();
        $this->configureDefaults();
        $this->configureRateLimiting();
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

        // Luật mật khẩu chung cho CRM và app vựa, giống nhau ở mọi môi trường: ít nhất 8 ký tự,
        // có cả chữ và số. Nhờ vậy mật khẩu toàn số (12345678, chính số điện thoại) không qua.
        // Mọi chỗ đặt mật khẩu mới dùng Password::defaults(), không tự khai luật riêng.
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());
    }

    /**
     * Giới hạn tần suất chung để một máy hay một tài khoản không gửi dồn dập làm nghẽn máy chủ.
     * Mức đặt rộng hơn nhiều so với lúc dùng thật: app gửi bù cả trăm đơn sau khi mất mạng lâu
     * hay trang danh sách tải vài trăm ảnh sản phẩm vẫn không chạm ngưỡng.
     * Đăng nhập có giới hạn riêng chặt hơn (FortifyServiceProvider, Api\V1\AuthController).
     */
    protected function configureRateLimiting(): void
    {
        // API của app vựa: theo tài khoản khi đã đăng nhập, theo địa chỉ mạng khi chưa.
        RateLimiter::for('api', fn (Request $request): Limit => $request->user()
            ? Limit::perMinute(600)->by('api-user:'.$request->user()->getAuthIdentifier())->response(self::tooMany(...))
            : Limit::perMinute(60)->by('api-ip:'.$request->ip())->response(self::tooMany(...)));

        // Webhook SePay: mọi giao dịch của các tài khoản đã liên kết đều tới từ vài địa chỉ của SePay.
        // Bị 429 thì SePay chỉ gửi lại khi webhook bật "Tự động gửi lại khi server trả lỗi", nên
        // ngưỡng đặt cao hơn hẳn lượng giao dịch thật; vẫn chặn được người lạ gọi dồn dập không khóa.
        RateLimiter::for('sepay-webhook', fn (Request $request): Limit => Limit::perMinute(SepayWebhook::MAX_PER_MINUTE)
            ->by('sepay-webhook:'.$request->ip())
            ->response(self::tooMany(...)));

        // Tải ảnh, video nhận hàng: mỗi tệp tới 15 MB ảnh hoặc vài trăm MB video, chặn đầy ổ đĩa.
        RateLimiter::for('uploads', function (Request $request): array {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return [
                Limit::perMinute(30)->by('upload-minute:'.$key)->response(self::tooMany(...)),
                Limit::perHour(300)->by('upload-hour:'.$key)->response(self::tooMany(...)),
            ];
        });

        // Trang CRM.
        RateLimiter::for('web', fn (Request $request): Limit => $request->user()
            ? Limit::perMinute(1000)->by('web-user:'.$request->user()->getAuthIdentifier())
            : Limit::perMinute(120)->by('web-ip:'.$request->ip()));

        // Lệnh nặng (báo cáo, bản chụp dữ liệu cho app): mỗi lệnh quét nhiều bảng, nên một tài
        // khoản bị lộ không được gọi liên tục tới mức chung của API hay trang CRM.
        RateLimiter::for('heavy', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('heavy:'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(self::tooMany(...)));
    }

    /**
     * Câu báo khi gửi quá nhanh, cùng dạng lỗi nghiệp vụ của API để app hiện thẳng.
     *
     * @param  array<string, int|string>  $headers
     */
    private static function tooMany(Request $request, array $headers): Response
    {
        return TooManyRequests::response($request, (int) ($headers['Retry-After'] ?? 60), $headers);
    }

    /**
     * APP_DEBUG=true trên máy chủ thật làm trang lỗi lộ mã nguồn, biến môi trường và mật khẩu cơ
     * sở dữ liệu. Lỡ để quên thì tự tắt khi APP_ENV=production; lỗi vẫn ghi đủ trong log.
     */
    protected function forceDebugOffInProduction(): void
    {
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
        }
    }
}
