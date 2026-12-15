<?php

namespace App\Enums;

use App\Support\MarketSettings;
use Carbon\CarbonImmutable;

/**
 * Loại ca trong một ngày bán. Vựa 1 ca dùng full; vựa 2 ca dùng morning rồi night.
 *
 * Ca sáng chạy từ giờ chuyển ngày (06:00) tới giờ bắt đầu ca tối (18:00), ca tối từ đó tới giờ chuyển
 * ngày hôm sau. Ca tối mang ngày nó bắt đầu. Các hàm nhận $day là 00:00 của ngày ca, theo giờ nghiệp vụ.
 */
enum ShiftSlot: string
{
    case Full = 'full';
    case Morning = 'morning';
    case Night = 'night';

    /** Tên đứng trước ngày: "Ca ngày 15/12", "Ca sáng 15/12", "Ca tối 15/12". */
    public function label(): string
    {
        return match ($this) {
            self::Full => 'Ca ngày',
            self::Morning => 'Ca sáng',
            self::Night => 'Ca tối',
        };
    }

    /** Thứ tự trong ngày, để so ca nào sau ca nào. */
    public function order(): int
    {
        return match ($this) {
            self::Full => 0,
            self::Morning => 1,
            self::Night => 2,
        };
    }

    /** Giờ bắt đầu theo lịch; ca cả ngày không có giờ cố định nên để trống. */
    public function startsAt(CarbonImmutable $day): ?CarbonImmutable
    {
        return match ($this) {
            self::Full => null,
            self::Morning => $day->addMinutes(MarketSettings::minutes('rollover_time')),
            self::Night => $day->addMinutes(MarketSettings::minutes('night_start_time')),
        };
    }

    /** Giờ kết thúc theo lịch; ca cả ngày không có giờ cố định nên để trống. */
    public function endsAt(CarbonImmutable $day): ?CarbonImmutable
    {
        return match ($this) {
            self::Full => null,
            self::Morning => $day->addMinutes(MarketSettings::minutes('night_start_time')),
            self::Night => $day->addDay()->addMinutes(MarketSettings::minutes('rollover_time')),
        };
    }

    /** Từ lúc nào thì chốt được: ca cả ngày từ 00:00 hôm sau, ca sáng và ca tối sớm hơn giờ kết thúc một chút. */
    public function dueAt(CarbonImmutable $day): CarbonImmutable
    {
        return $this->endsAt($day)?->subMinutes(MarketSettings::int('close_early_minutes')) ?? $day->addDay();
    }
}
