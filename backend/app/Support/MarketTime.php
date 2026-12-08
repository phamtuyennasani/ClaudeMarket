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

    /** Số ngày lịch đã trôi qua kể từ một thời điểm, tính theo giờ nghiệp vụ. */
    public static function ageDays(DateTimeInterface $time): int
    {
        return (int) self::local($time)->startOfDay()->diffInDays(self::today());
    }
}
