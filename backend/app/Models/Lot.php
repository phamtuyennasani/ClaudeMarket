<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Models\Concerns\HasProductLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
     * Quy cách riêng của lô này, có sau khi vựa phân lại hàng. Lô khác của cùng sản phẩm không thấy.
     *
     * @return HasMany<ProductPackaging, $this>
     */
    public function packagings(): HasMany
    {
        return $this->hasMany(ProductPackaging::class)->where('is_active', true)->orderByDesc('is_lot_default')->orderBy('id');
    }

    /** @return HasMany<LotRepack, $this> */
    public function repacks(): HasMany
    {
        return $this->hasMany(LotRepack::class);
    }

    /** Quy cách đang bày bán khi phần còn lại đã phân hết sang quy cách khác; null là vẫn bán theo quy cách nhập. */
    public function salePackaging(): ?ProductPackaging
    {
        return $this->packagings->firstWhere('is_lot_default', true);
    }

    /**
     * Đơn vị và giá đang bán của lô. Tiền nhà cung cấp, giá cho lái, giá vốn không dùng số này: chúng luôn tính
     * theo quy cách nhập (`unit_base_qty`).
     *
     * @return array{unit_name: string, unit_base_qty: int, price: int|null}
     */
    public function saleUnit(): array
    {
        $packaging = $this->salePackaging();

        return $packaging === null
            ? ['unit_name' => $this->unit_name, 'unit_base_qty' => $this->unit_base_qty, 'price' => $this->default_sale_price]
            : ['unit_name' => $packaging->unit_name, 'unit_base_qty' => $packaging->base_qty, 'price' => $packaging->sale_price];
    }

    /**
     * Số thực nhận sau các lần thương lái điều chỉnh, theo đơn vị gốc (phần nghìn). Tiền nhà cung cấp và lợi nhuận
     * thương lái tính theo số này nên không gồm các lần điều chỉnh chỉ đổi tồn.
     */
    public function netReceivedQty(): int
    {
        return $this->received_qty + $this->adjusted_qty;
    }

    /** Hao hụt đã ghi khi chốt ca và khi phân lại hàng: phần còn thiếu sau khi trừ đã bán, còn lại và mọi lần thương lái điều chỉnh. */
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
