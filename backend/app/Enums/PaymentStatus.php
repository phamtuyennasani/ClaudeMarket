<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Paid = 'paid';
    case Partial = 'partial';
    case Debt = 'debt';

    public static function for(int $total, int $paid): self
    {
        return match (true) {
            $paid >= $total => self::Paid,
            $paid <= 0 => self::Debt,
            default => self::Partial,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Trả đủ',
            self::Partial => 'Trả một phần',
            self::Debt => 'Ghi nợ',
        };
    }
}
