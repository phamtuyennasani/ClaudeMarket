<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use App\Support\MarketTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ReceiptStatus::class,
            'receipt_date' => 'date',
            'revision' => 'integer',
            'received_on_behalf' => 'boolean',
            'short_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'bao_price_due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Receipt $receipt): void {
            if ($receipt->getAttribute('receipt_date') === null) {
                $receipt->setAttribute('receipt_date', MarketTime::today()->toDateString());
            }
        });
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /**
     * Phiếu gốc, chỉ có ở phiếu lập cho phần hàng nhận dư.
     *
     * @return BelongsTo<Receipt, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<ReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<ReceiptExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(ReceiptExpense::class)->orderBy('id');
    }

    /** @return HasMany<Lot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }
}
