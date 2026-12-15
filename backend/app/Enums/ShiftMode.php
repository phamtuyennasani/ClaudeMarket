<?php

namespace App\Enums;

/** Số ca mỗi ngày của một vựa. */
enum ShiftMode: string
{
    case One = 'one';
    case Two = 'two';

    public function label(): string
    {
        return match ($this) {
            self::One => '1 ca mỗi ngày',
            self::Two => '2 ca mỗi ngày',
        };
    }

    public function other(): self
    {
        return $this === self::One ? self::Two : self::One;
    }
}
