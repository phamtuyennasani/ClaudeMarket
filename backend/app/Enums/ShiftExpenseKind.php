<?php

namespace App\Enums;

/**
 * Loại khoản chi của vựa trong ca. Ba khoản cố định (bốc xếp, cước xe, lương) vựa chỉ nhập số tiền;
 * khoản khác thì vựa tự đặt tên.
 */
enum ShiftExpenseKind: string
{
    case Loading = 'loading';
    case Freight = 'freight';
    case Wage = 'wage';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Loading => 'Bốc xếp',
            self::Freight => 'Cước xe',
            self::Wage => 'Lương',
            self::Other => 'Khoản khác',
        };
    }

    public function isFixed(): bool
    {
        return $this !== self::Other;
    }
}
