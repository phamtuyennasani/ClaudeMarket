<?php

namespace App\Models;

use App\Enums\ShiftExpenseKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một khoản sạp chi trong ca, ghi lúc chốt ca. */
class ShiftExpense extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => ShiftExpenseKind::class,
            'amount' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
