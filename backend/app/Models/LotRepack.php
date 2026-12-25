<?php

namespace App\Models;

use App\Casts\QtyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một lần phân lại hàng của một lô: bỏ phần hư và (hoặc) đóng phần còn lại sang quy cách khác.
 */
class LotRepack extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'before_qty' => QtyCast::class,
            'spoiled_qty' => QtyCast::class,
            'after_qty' => QtyCast::class,
            'unit_base_qty' => QtyCast::class,
            'sale_price' => 'integer',
            'is_whole' => 'boolean',
        ];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
