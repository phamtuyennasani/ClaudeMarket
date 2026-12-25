<?php

namespace App\Models;

use App\Support\VietText;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Ghi tên thì ghi luôn bản không dấu để tìm kiếm.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): array => ['name' => $value, 'search_name' => VietText::fold($value)],
        );
    }

    /**
     * Quy cách chung của sản phẩm, không gồm quy cách riêng của từng lô.
     *
     * @return HasMany<ProductPackaging, $this>
     */
    public function packagings(): HasMany
    {
        return $this->hasMany(ProductPackaging::class)->whereNull('lot_id')->orderBy('sort_order')->orderBy('id');
    }
}
