<?php

namespace App\Models;

use App\Casts\QtyCast;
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
