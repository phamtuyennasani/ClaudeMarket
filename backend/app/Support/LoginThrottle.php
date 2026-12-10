<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Giới hạn số lần nhập sai mật khẩu trên một số điện thoại, tính chung cho CRM và app sạp và
 * không phụ thuộc địa chỉ mạng. Giới hạn theo cặp số điện thoại + địa chỉ mạng (5 lần một phút)
 * vẫn chạy riêng ở từng cửa; lớp này chặn việc đổi địa chỉ mạng để dò tiếp mật khẩu của một số.
 */
final class LoginThrottle
{
    /** Số lần sai được phép trong một khoảng [DECAY_SECONDS]. */
    public const MAX_ATTEMPTS = 20;

    public const DECAY_SECONDS = 900;

    private static ?string $dummyHash = null;

    /** Số giây còn phải chờ; 0 là chưa bị chặn. */
    public static function secondsBlocked(?string $phone): int
    {
        if ($phone === null || ! RateLimiter::tooManyAttempts(self::key($phone), self::MAX_ATTEMPTS)) {
            return 0;
        }

        return max(1, RateLimiter::availableIn(self::key($phone)));
    }

    public static function hit(?string $phone): void
    {
        if ($phone !== null) {
            RateLimiter::hit(self::key($phone), self::DECAY_SECONDS);
        }
    }

    /** Đăng nhập đúng thì đếm lại từ đầu. */
    public static function clear(?string $phone): void
    {
        if ($phone !== null) {
            RateLimiter::clear(self::key($phone));
        }
    }

    /** Câu báo khi một số bị chặn, dùng chung cho CRM và app. */
    public static function message(int $seconds): string
    {
        return 'Số này nhập sai mật khẩu quá nhiều lần. Chờ '.max(1, (int) ceil($seconds / 60)).' phút rồi thử lại.';
    }

    /**
     * So mật khẩu với một mã băm giả khi số điện thoại không có tài khoản, để thời gian trả lời
     * không cho biết số nào có tài khoản.
     */
    public static function burn(string $password): void
    {
        Hash::check($password, self::$dummyHash ??= Hash::make('khong-co-tai-khoan-nay'));
    }

    private static function key(string $phone): string
    {
        return 'login-phone:'.$phone;
    }
}
