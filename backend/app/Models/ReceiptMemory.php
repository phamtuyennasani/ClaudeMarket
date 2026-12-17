<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReceiptMemory extends Model
{
    protected $table = 'assistant_receipt_memories';

    protected $guarded = [];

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

    /** @return BelongsTo<ProductPackaging, $this> */
    public function packaging(): BelongsTo
    {
        return $this->belongsTo(ProductPackaging::class);
    }

    public function usable(): bool
    {
        return match ($this->kind) {
            'product' => (bool) $this->product?->is_active,
            'supplier' => (bool) $this->supplier?->is_active,
            'packaging' => $this->product?->is_active && $this->packaging?->is_active
                && $this->packaging->product_id === $this->product_id && $this->packaging->base_qty === $this->pack_milli,
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this->kind) {
            'product' => $this->product->name ?? '',
            'supplier' => $this->supplier ? $this->supplier->code.' · '.$this->supplier->name : '',
            'packaging' => $this->packaging ? $this->packaging->label.' · '.$this->product?->name : '',
            default => '',
        };
    }
}
