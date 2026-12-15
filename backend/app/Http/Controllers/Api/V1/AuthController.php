<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Models\PushInstallation;
use App\Models\User;
use App\Services\Activity;
use App\Services\AppContext;
use App\Support\LoginThrottle;
use App\Support\MarketTime;
use App\Support\VietText;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends ApiController
{
    /** Quyền đánh dấu phiên ghi nhớ trên token của app. */
    public const REMEMBER = 'remember';

    public function __construct(private readonly AppContext $context) {}

    /**
     * Đăng nhập bằng số điện thoại và mật khẩu. Mỗi máy nhận một token riêng.
     * Vân tay hoặc khuôn mặt do máy giữ: app chỉ dùng nó để mở token đã lưu.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'device_type' => ['nullable', 'in:phone,tablet'],
            // `web`: bản app chạy trên trình duyệt (dùng để soát giao diện).
            'platform' => ['nullable', 'in:android,ios,ipados,web'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $phone = VietText::phone($data['phone']);
        $throttleKey = 'app-login:'.$phone.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw new DomainException(
                'Nhập sai nhiều lần. Chờ '.RateLimiter::availableIn($throttleKey).' giây rồi thử lại.',
                'TOO_MANY_ATTEMPTS',
                429,
            );
        }

        // Giới hạn theo số điện thoại trên mọi địa chỉ mạng, chung với CRM.
        if (($wait = LoginThrottle::secondsBlocked($phone)) > 0) {
            throw new DomainException(LoginThrottle::message($wait), 'TOO_MANY_ATTEMPTS', 429);
        }

        // Giới hạn theo địa chỉ mạng trên mọi số điện thoại, chung với CRM.
        if (($wait = LoginThrottle::ipSecondsBlocked($request->ip())) > 0) {
            throw new DomainException(LoginThrottle::ipMessage($wait), 'TOO_MANY_ATTEMPTS', 429);
        }

        $user = $phone === null ? null : User::query()->where('phone', $phone)->first();

        if ($user === null) {
            LoginThrottle::burn($data['password']);
        }

        // Tài khoản CRM (chủ, nhân viên thương lái) không dùng app: trả lời y như sai mật khẩu, để app
        // không thành chỗ thử mật khẩu CRM.
        if ($user === null || ! Hash::check($data['password'], $user->password) || ! $user->isStallStaff()) {
            RateLimiter::hit($throttleKey, 60);
            LoginThrottle::hit($phone, $request->ip());

            throw DomainException::invalid('Số điện thoại hoặc mật khẩu không đúng.', 'INVALID_CREDENTIALS');
        }

        if (! $user->is_active) {
            throw DomainException::forbidden('Tài khoản đã bị khóa. Hãy báo thương lái.', 'ACCOUNT_LOCKED');
        }

        $stall = $user->stall;

        if ($stall === null || ! $stall->is_active) {
            throw DomainException::forbidden('Tài khoản chưa được gán vào vựa đang hoạt động.', 'NO_STALL');
        }

        RateLimiter::clear($throttleKey);
        LoginThrottle::clear($phone);

        $remember = (bool) ($data['remember'] ?? false);
        $deviceType = $data['device_type'] ?? 'phone';
        $expiresAt = self::expiry($remember);

        $token = $user->createToken(
            $data['device_name'] ?? ($deviceType === 'tablet' ? 'Tablet' : 'Điện thoại'),
            self::abilities($remember),
            $expiresAt,
        );

        $token->accessToken->forceFill([
            'device_type' => $deviceType,
            'platform' => $data['platform'] ?? null,
        ])->save();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_device' => mb_substr($token->accessToken->name, 0, 30),
        ])->save();

        Activity::log($stall->id, $user, 'auth.login', null, ['device' => $token->accessToken->name]);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => MarketTime::iso($expiresAt),
            ...$this->context->build($user, $stall, $token->accessToken),
        ]);
    }

    /**
     * Đổi hạn của phiên trên máy đang gọi. App gửi `remember: true` khi bật vân tay hoặc
     * khuôn mặt (token phải sống tới lúc mở bằng vân tay), `false` khi tắt mà người dùng
     * không tích "Ghi nhớ đăng nhập" (token lại hết hạn sau `market.session_hours` giờ).
     *
     * Phiên ghi nhớ không sống mãi: hết hạn sau `market.remember_days` ngày không dùng, mỗi lần
     * dùng thì hạn lùi ra (xem EnsureStallStaff).
     */
    public function remember(Request $request): JsonResponse
    {
        $data = $request->validate(['remember' => ['required', 'boolean']]);
        $token = $this->deviceToken($request);

        if ($token === null) {
            throw DomainException::invalid('Không tìm thấy phiên đăng nhập của máy này.', 'DEVICE_NOT_FOUND');
        }

        $remember = (bool) $data['remember'];
        $expiresAt = self::expiry($remember);
        $token->forceFill(['abilities' => self::abilities($remember), 'expires_at' => $expiresAt])->save();

        return response()->json(['expires_at' => MarketTime::iso($expiresAt)]);
    }

    /** Phiên thường hết hạn sau vài giờ; phiên ghi nhớ hết hạn sau một số ngày không dùng. */
    public static function expiry(bool $remember): CarbonInterface
    {
        return $remember
            ? now()->addDays(max(1, (int) config('market.remember_days', 30)))
            : now()->addHours((int) config('market.session_hours', 16));
    }

    /**
     * Quyền ghi trên token. `remember` đánh dấu phiên ghi nhớ, để mỗi lần dùng thì lùi hạn.
     *
     * @return array<int, string>
     */
    private static function abilities(bool $remember): array
    {
        return $remember ? ['stall-app', self::REMEMBER] : ['stall-app'];
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $this->deviceToken($request);

        if ($token !== null) {
            PushInstallation::query()->where('token_id', $token->getKey())->delete();
            $token->delete();
        }

        return response()->json(['message' => 'Đã đăng xuất khỏi máy này.']);
    }
}
