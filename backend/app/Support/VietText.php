<?php

namespace App\Support;

use Illuminate\Support\Str;

final class VietText
{
    /** Bỏ dấu và viết thường để tìm kiếm kiểu gõ không dấu. */
    public static function fold(?string $value): string
    {
        $value = Str::of((string) $value)->ascii()->lower()->squish()->value();

        return $value;
    }

    /** Giữ lại chữ số của số điện thoại, ví dụ "0935 555 447" thành "0935555447". */
    public static function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /** Hai chữ cái đầu để hiện trong vòng tròn tên khách, ví dụ "Quán cơm Út Mười" thành "ÚM". */
    public static function initials(string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));

        if ($words === []) {
            return '';
        }

        $picked = count($words) >= 2 ? array_slice($words, -2) : $words;

        return mb_strtoupper(implode('', array_map(fn (string $w): string => mb_substr($w, 0, 1), $picked)));
    }
}
