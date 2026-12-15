<?php

namespace App\Support;

use App\Models\BankTransfer;
use App\Models\Setting;
use DateTimeInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Khóa bí mật của webhook SePay (thương lái tạo ở CRM, trang Chuyển khoản) và cách kiểm một
 * lệnh webhook có đúng từ SePay không.
 *
 * Cùng một khóa dùng được cho hai cách xác thực của SePay: HMAC-SHA256 (SePay ký từng lệnh,
 * khuyên dùng) hoặc API Key (header `Authorization: Apikey <khóa>`). Khóa lưu mã hóa bằng
 * APP_KEY trong bảng settings; đổi APP_KEY thì phải tạo khóa mới.
 */
final class SepayWebhook
{
    private const KEY = 'sepay_webhook_key';

    /** Lệnh ký bằng HMAC phải trong khoảng này quanh giờ máy chủ (giây), chặn gửi lại lệnh cũ. */
    public const MAX_SKEW = 300;

    /** Số lệnh webhook nhận từ một địa chỉ mạng trong một phút (giới hạn "sepay-webhook"). */
    public const MAX_PER_MINUTE = 600;

    public static function key(): ?string
    {
        $stored = Setting::query()->whereKey(self::KEY)->first();
        if ($stored === null || $stored->value === null || $stored->value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored->value);
        } catch (DecryptException) {
            return null;
        }
    }

    /** Lúc tạo khóa đang dùng. */
    public static function keyCreatedAt(): ?DateTimeInterface
    {
        return self::key() === null ? null : Setting::query()->whereKey(self::KEY)->first()?->updated_at;
    }

    /** Tạo khóa mới (khóa cũ thôi dùng được ngay). */
    public static function generate(): string
    {
        $key = Str::random(48);
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => Crypt::encryptString($key)]);

        return $key;
    }

    public static function disable(): void
    {
        Setting::query()->whereKey(self::KEY)->delete();
    }

    /** Địa chỉ dán vào SePay (my.sepay.vn, mục Webhooks). */
    public static function url(): string
    {
        return route('api.webhooks.sepay');
    }

    /** Lệnh có chữ ký HMAC hợp lệ hoặc API Key đúng. Chưa tạo khóa thì không lệnh nào hợp lệ. */
    public static function verify(Request $request): bool
    {
        $key = self::key();
        if ($key === null) {
            return false;
        }

        $signature = (string) $request->header('X-SePay-Signature', '');
        if ($signature !== '') {
            $timestamp = (int) $request->header('X-SePay-Timestamp', '0');
            if (abs(time() - $timestamp) > self::MAX_SKEW) {
                return false;
            }

            $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $key);

            return hash_equals($expected, $signature);
        }

        $auth = (string) $request->header('Authorization', '');
        if (! str_starts_with($auth, 'Apikey ')) {
            return false;
        }

        return hash_equals($key, trim(substr($auth, 7)));
    }

    /** Lần gần nhất SePay báo giao dịch về. */
    public static function lastReceivedAt(): ?DateTimeInterface
    {
        return BankTransfer::query()->latest('id')->first()?->created_at;
    }
}
