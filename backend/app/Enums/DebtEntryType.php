<?php

namespace App\Enums;

enum DebtEntryType: string
{
    case Opening = 'opening';
    case Sale = 'sale';
    case Collection = 'collection';
    case CollectionReversal = 'collection_reversal';
    case SaleReturn = 'sale_return';
    /** Thương lái sửa số nợ trên CRM: cộng thêm hoặc trừ bớt, có lý do, không phải tiền thu. */
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Nợ ban đầu',
            self::Sale => 'Đơn ghi nợ',
            self::Collection => 'Thu nợ',
            self::CollectionReversal => 'Đảo thu nợ',
            self::SaleReturn => 'Trả hàng trừ nợ',
            self::Adjustment => 'Điều chỉnh nợ',
        };
    }
}
