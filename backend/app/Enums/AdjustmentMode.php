<?php

namespace App\Enums;

/** Cách tính một lần điều chỉnh tồn. */
enum AdjustmentMode: string
{
    /** Số thực nhận sai: tồn, khoản phải trả nhà cung cấp và lợi nhuận thương lái cùng tính lại. */
    case Supplier = 'supplier';

    /** Chỉ đổi tồn: tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên. */
    case StockOnly = 'stock';

    public function label(): string
    {
        return match ($this) {
            self::Supplier => 'Tính lại tiền nhà cung cấp',
            self::StockOnly => 'Chỉ đổi tồn',
        };
    }
}
