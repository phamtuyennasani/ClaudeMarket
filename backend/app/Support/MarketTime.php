<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class MarketTime
{
    public static function tz(): string
    {
        return (string) config('market.timezone', 'Asia/Ho_Chi_Minh');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function local(DateTimeInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(self::tz());
    }

    /** Chuỗi ISO 8601 theo giờ nghiệp vụ để trả ra API. */
    public static function iso(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : self::local($time)->toIso8601String();
    }

    /**
     * Giờ app gửi lên (ISO 8601; thiếu múi giờ thì hiểu là giờ nghiệp vụ). Đồng hồ máy chạy
     * nhanh thì lấy giờ máy chủ, để không có giao dịch nào mang giờ tương lai.
     */
    public static function fromClient(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Đổi về múi giờ của app: Eloquent ghi giờ đồng hồ của đối tượng, không tự đổi múi.
        $at = CarbonImmutable::parse($value, self::tz())->setTimezone((string) config('app.timezone'));

        return $at->isFuture() ? CarbonImmutable::now() : $at;
    }

    /** Số ngày lịch đã trôi qua kể từ một thời điểm, tính theo giờ nghiệp vụ. */
    public static function ageDays(DateTimeInterface $time): int
    {
        return (int) self::local($time)->startOfDay()->diffInDays(self::today());
    }
}
