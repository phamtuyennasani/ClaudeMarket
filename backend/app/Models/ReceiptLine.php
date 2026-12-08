<?php

namespace App\Models;

use App\Casts\QtyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReceiptLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_base_qty' => QtyCast::class,
            'expected_qty' => QtyCast::class,
            'received_qty' => QtyCast::class,
            'default_sale_price' => 'integer',
            'bao_price' => 'integer',
            'cost_price' => 'integer',
        ];
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasOne<Lot, $this> */
    public function lot(): HasOne
    {
        return $this->hasOne(Lot::class);
    }

    /** @return HasMany<ReceiptLineMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(ReceiptLineMedia::class);
    }
}
