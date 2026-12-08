<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Enums\ShiftStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ShiftStatus::class,
            'work_date' => 'date',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'order_seq' => 'integer',
            'orders_count' => 'integer',
            'revenue' => 'integer',
            'collected' => 'integer',
            'shrink_qty' => QtyCast::class,
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftStatus::Open;
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<ShiftCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(ShiftCount::class);
    }
}
