<?php

namespace App\Support;

/**
 * Ngân hàng nhận chuyển khoản của vựa (`config/banks.php`). Vựa lưu mã BIN của ngân hàng,
 * app dùng mã đó để tạo mã QR VietQR qua SePay.
 */
final class Banks
{
    /** @return array<int, array{bin: string, code: string, short_name: string, name: string}> */
    public static function all(): array
    {
        /** @var array<int, array{bin: string, code: string, short_name: string, name: string}> $banks */
        $banks = config('banks', []);

        return $banks;
    }

    /** @return array{bin: string, code: string, short_name: string, name: string}|null */
    public static function find(?string $bin): ?array
    {
        if ($bin === null || $bin === '') {
            return null;
        }

        foreach (self::all() as $bank) {
            if ($bank['bin'] === $bin) {
                return $bank;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    public static function bins(): array
    {
        return array_column(self::all(), 'bin');
    }
}
