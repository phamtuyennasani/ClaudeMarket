<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Receive = 'receive';
    case Sale = 'sale';
    case SaleEdit = 'sale_edit';
    case SaleReturn = 'sale_return';
    case Shrinkage = 'shrinkage';
    // Thương lái điều chỉnh tồn trên CRM.
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Receive => 'Nhận hàng',
            self::Sale => 'Bán',
            self::SaleEdit => 'Sửa đơn',
            self::SaleReturn => 'Khách trả',
            self::Shrinkage => 'Hao hụt',
            self::Adjustment => 'Điều chỉnh',
        };
    }
}
