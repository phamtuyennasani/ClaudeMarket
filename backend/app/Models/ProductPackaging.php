<?php

namespace App\Models;

use App\Casts\QtyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quy cách bán. Để trống lot_id là quy cách chung của sản phẩm; có lot_id là quy cách riêng của đúng lô đó,
 * vựa tạo khi phân lại hàng, kèm giá bán riêng.
 */
class ProductPackaging extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['base_qty' => QtyCast::class, 'is_active' => 'boolean', 'sale_price' => 'integer', 'is_lot_default' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
