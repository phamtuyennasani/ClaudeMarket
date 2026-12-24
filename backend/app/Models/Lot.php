<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Models\Concerns\HasProductLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lot extends Model
{
    use HasProductLabel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_base_qty' => QtyCast::class,
            'received_qty' => QtyCast::class,
            'remaining_qty' => QtyCast::class,
            'adjusted_qty' => QtyCast::class,
            'stock_only_qty' => QtyCast::class,
            'cost_price' => 'integer',
            'default_sale_price' => 'integer',
            'bao_price' => 'integer',
            'received_at' => 'datetime',
            'bao_price_set_at' => 'datetime',
            'bao_price_locked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<ReceiptLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(ReceiptLine::class, 'receipt_line_id');
    }

    /**
     * Số thực nhận sau các lần thương lái điều chỉnh, theo đơn vị gốc (phần nghìn). Tiền nhà cung cấp và lợi nhuận
     * thương lái tính theo số này nên không gồm các lần điều chỉnh chỉ đổi tồn.
     */
    public function netReceivedQty(): int
    {
        return $this->received_qty + $this->adjusted_qty;
    }

    /** Hao hụt đã ghi khi chốt ca: phần còn thiếu sau khi trừ đã bán, còn lại và mọi lần thương lái điều chỉnh. */
    public function shrinkQty(int $soldBase): int
    {
        return max($this->netReceivedQty() + (int) $this->stock_only_qty - $soldBase - $this->remaining_qty, 0);
    }

    /** Giá vốn theo giá cho lái của một lượng đơn vị gốc, null khi lô chưa có giá cho lái. */
    public function baoCostOf(int $baseMilli): ?int
    {
        if ($this->bao_price === null || $this->unit_base_qty <= 0) {
            return null;
        }

        return (int) round($baseMilli * $this->bao_price / $this->unit_base_qty);
    }

    /**
     * Vựa nhập và sửa giá cho lái được cho tới khi dòng có giá vốn.
     * Lúc đó nếu chưa có giá cho lái thì vựa vẫn nhập được lần đầu.
     */
    public function isBaoPriceLocked(): bool
    {
        return $this->cost_price !== null && $this->bao_price !== null;
    }
}
