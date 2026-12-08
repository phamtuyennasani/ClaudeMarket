<?php

namespace App\Models;

use App\Casts\QtyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleReturnLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantity' => QtyCast::class,
            'base_qty' => QtyCast::class,
            'amount' => 'integer',
        ];
    }

    /** @return BelongsTo<SaleLine, $this> */
    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class);
    }
}
