<?php

namespace App\Models;

use App\Casts\QtyCast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_base_qty' => QtyCast::class,
            'quantity' => QtyCast::class,
            'base_qty' => QtyCast::class,
            'unit_price' => 'integer',
            'amount' => 'integer',
            'returned_quantity' => QtyCast::class,
            'returned_base_qty' => QtyCast::class,
            'returned_amount' => 'integer',
        ];
    }

    /**
     * Dòng chưa chốt giá: vựa bán trước với giá 0đ, nhập giá sau. Khách đã trả lại hết hàng của dòng thì thôi,
     * không còn gì để tính tiền.
     *
     * @param  Builder<SaleLine>  $query
     */
    public function scopeUnpriced(Builder $query): void
    {
        $query->where('unit_price', 0)->whereColumn('returned_quantity', '<', 'quantity');
    }

    /** Như {@see self::scopeUnpriced()}, cho dòng đã nạp. */
    public function isUnpriced(): bool
    {
        return $this->unit_price === 0 && $this->returned_quantity < $this->quantity;
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
