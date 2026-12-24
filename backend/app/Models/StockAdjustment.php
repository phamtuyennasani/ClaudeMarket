<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Enums\AdjustmentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'before_qty' => QtyCast::class,
            'delta_qty' => QtyCast::class,
            'after_qty' => QtyCast::class,
            'mode' => AdjustmentMode::class,
        ];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
