<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Models\Concerns\HasProductLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReceiptLine extends Model
{
    use HasProductLabel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_base_qty' => QtyCast::class,
            'expected_qty' => QtyCast::class,
            'received_qty' => QtyCast::class,
            'over_qty' => QtyCast::class,
            'over_resolved_at' => 'datetime',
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

    /** Vựa báo nhận dư mà thương lái chưa lập phiếu cho phần dư, cũng chưa bỏ qua. */
    public function isOverPending(): bool
    {
        return (int) $this->over_qty > 0 && $this->over_resolved_at === null;
    }

    /**
     * Phiếu đã lập cho phần nhận dư của dòng này.
     *
     * @return BelongsTo<Receipt, $this>
     */
    public function overReceipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class, 'over_receipt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function overResolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'over_resolved_by');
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
