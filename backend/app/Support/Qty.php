<?php

namespace App\Support;

/**
 * Số lượng được giữ trong PHP bằng số nguyên phần nghìn (1 kg = 1000) để cộng trừ
 * không sai số. Cơ sở dữ liệu lưu decimal 3 chữ số, API trả số thập phân thường.
 */
final class Qty
{
    public const SCALE = 1000;

    public static function milli(int|float|string|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return (int) round(((float) $value) * self::SCALE);
    }

    /** Chuỗi decimal để ghi xuống cơ sở dữ liệu. */
    public static function dec(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);

        return sprintf('%s%d.%03d', $sign, intdiv($abs, self::SCALE), $abs % self::SCALE);
    }

    /** Số để đưa ra JSON: 2000 thành 2, 2500 thành 2.5. */
    public static function num(?int $milli): int|float|null
    {
        if ($milli === null) {
            return null;
        }

        return $milli % self::SCALE === 0 ? intdiv($milli, self::SCALE) : $milli / self::SCALE;
    }

    /** Thành tiền của một lượng theo đơn giá, làm tròn tới đồng. */
    public static function amount(int $qtyMilli, int $unitPrice): int
    {
        return (int) round($qtyMilli * $unitPrice / self::SCALE);
    }

    /** Đổi số lượng theo quy cách sang đơn vị gốc. */
    public static function toBase(int $qtyMilli, int $unitBaseMilli): int
    {
        return (int) round($qtyMilli * $unitBaseMilli / self::SCALE);
    }

    /** Đổi lượng đơn vị gốc sang số quy cách, cắt bớt phần lẻ dưới một phần nghìn. */
    public static function toUnits(int $baseMilli, int $unitBaseMilli): int
    {
        if ($unitBaseMilli <= 0) {
            return 0;
        }

        return (int) floor($baseMilli * self::SCALE / $unitBaseMilli);
    }
}
