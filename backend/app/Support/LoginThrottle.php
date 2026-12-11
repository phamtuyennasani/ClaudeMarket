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

    /** Số lần sai một địa chỉ mạng được phép trong một phút, trên mọi số điện thoại. */
    public const MAX_ATTEMPTS_PER_IP = 30;

    private static ?string $dummyHash = null;

    /** Số giây còn phải chờ; 0 là chưa bị chặn. */
    public static function secondsBlocked(?string $phone): int
    {
        if ($phone === null || ! RateLimiter::tooManyAttempts(self::key($phone), self::MAX_ATTEMPTS)) {
            return 0;
        }

        return max(1, RateLimiter::availableIn(self::key($phone)));
    }

    /**
     * Ghi một lần nhập sai. Truyền thêm địa chỉ mạng để tính cả giới hạn theo địa chỉ
     * ({@see self::ipSecondsBlocked()}).
     */
    public static function hit(?string $phone, ?string $ip = null): void
    {
        if ($phone !== null) {
            RateLimiter::hit(self::key($phone), self::DECAY_SECONDS);
        }

        if ($ip !== null) {
            RateLimiter::hit(self::ipKey($ip), 60);
        }
    }

    /**
     * Số giây một địa chỉ mạng còn phải chờ vì nhập sai quá {@see self::MAX_ATTEMPTS_PER_IP} lần
     * một phút, tính chung mọi số điện thoại và cả hai cửa (CRM, app). Giới hạn theo cặp số + địa
     * chỉ không chặn được kiểu thử mỗi lần một số khác; mỗi lần thử tốn một phép băm mật khẩu
     * (cố ý chậm), nên thử dồn dập từ một địa chỉ là cách làm nghẽn bộ xử lý của máy chủ.
     */
    public static function ipSecondsBlocked(?string $ip): int
    {
        if ($ip === null || ! RateLimiter::tooManyAttempts(self::ipKey($ip), self::MAX_ATTEMPTS_PER_IP)) {
            return 0;
        }

        return max(1, RateLimiter::availableIn(self::ipKey($ip)));
    }

    public static function ipMessage(int $seconds): string
    {
        return 'Mạng này nhập sai mật khẩu quá nhiều lần. Chờ '.max(1, $seconds).' giây rồi thử lại.';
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

    private static function ipKey(string $ip): string
    {
        return 'login-ip:'.$ip;
    }
}
