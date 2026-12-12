<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Support\LoginThrottle;
use App\Support\VietText;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

/**
 * Đăng nhập CRM: chỉ còn đăng nhập và đăng xuất, tra tài khoản theo số điện thoại.
 * Đăng ký, quên mật khẩu, xác minh thư, mã hai lớp và passkey đều tắt ở config/fortify.php;
 * tài khoản do chủ đầu mối tạo và đặt lại mật khẩu trong CRM.
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Chỉ chủ đầu mối và nhân viên đầu mối đang hoạt động vào được CRM.
     * Lý do bị từ chối chỉ nói ra sau khi mật khẩu đã đúng, để người lạ không dò được số nào có tài khoản.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): User {
            $phone = VietText::phone($request->string(Fortify::username())->toString());
            $password = $request->string('password')->toString();

            // Giới hạn theo số điện thoại trên mọi địa chỉ mạng, chung với app sạp.
            if (($wait = LoginThrottle::secondsBlocked($phone)) > 0) {
                throw ValidationException::withMessages([
                    Fortify::username() => LoginThrottle::message($wait),
                ])->status(429);
            }

            // Giới hạn theo địa chỉ mạng trên mọi số điện thoại, chung với app sạp.
            if (($wait = LoginThrottle::ipSecondsBlocked($request->ip())) > 0) {
                throw ValidationException::withMessages([
                    Fortify::username() => LoginThrottle::ipMessage($wait),
                ])->status(429);
            }

            $user = $phone === null ? null : User::query()->where('phone', $phone)->first();

            if ($user === null) {
                LoginThrottle::burn($password);
            }

            if ($user === null || ! Hash::check($password, $user->password)) {
                LoginThrottle::hit($phone, $request->ip());

                throw ValidationException::withMessages([
                    Fortify::username() => 'Số điện thoại hoặc mật khẩu không đúng.',
                ]);
            }

            LoginThrottle::clear($phone);

            if ($user->isWholesaleStaff() && ! CrmAccess::staffEnabled()) {
                throw ValidationException::withMessages([
                    Fortify::username() => CrmAccess::STAFF_OFF,
                ]);
            }

            if (! $user->usesCrm()) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Tài khoản này dùng cho app của sạp, không đăng nhập CRM được.',
                ]);
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Tài khoản đã bị khóa. Hãy báo chủ đầu mối.',
                ]);
            }

            return $user;
        });
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));

        // CRM không có bước nhập lại mật khẩu; route này Fortify luôn đăng ký nên trả 404 cho gọn.
        Fortify::confirmPasswordView(fn () => abort(404));
    }

    /** Mỗi số điện thoại trên mỗi địa chỉ mạng được thử 5 lần một phút. */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $phone = VietText::phone($request->string(Fortify::username())->toString()) ?? '';

            return Limit::perMinute(5)
                ->by($phone.'|'.$request->ip())
                ->response(function (Request $request, array $headers): never {
                    throw ValidationException::withMessages([
                        Fortify::username() => sprintf(
                            'Nhập sai nhiều lần. Chờ %d giây rồi thử lại.',
                            max(1, (int) ($headers['Retry-After'] ?? 60)),
                        ),
                    ])->status(429);
                });
        });
    }
}
