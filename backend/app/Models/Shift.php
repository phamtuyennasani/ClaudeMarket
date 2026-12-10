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
            'expenses_total' => 'integer',
            'shrink_qty' => QtyCast::class,
            'confirmed_at' => 'datetime',
            'received_amount' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftStatus::Open;
    }

    /** Ca đã chốt và đang chờ đầu mối nhận tiền, xác nhận. */
    public function isPendingConfirm(): bool
    {
        return ! $this->isOpen() && $this->confirmed_at === null;
    }

    /**
     * Tiền sạp phải nộp về đầu mối (tiền báo cáo): tiền đã thu của ca trừ tổng chi sạp ghi lúc chốt.
     * Âm khi sạp chi nhiều hơn tiền thu được. Chỉ có nghĩa với ca đã chốt.
     */
    public function dueAmount(): int
    {
        return (int) $this->collected - (int) $this->expenses_total;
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

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<ShiftExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(ShiftExpense::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ShiftCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(ShiftCount::class);
    }
}
