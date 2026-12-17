<?php

namespace App\Models;

use App\Support\VietText;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'debt_balance' => 'integer',
            'opening_debt' => 'integer',
            'is_active' => 'boolean',
            'last_collected_at' => 'datetime',
        ];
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
     * @return Attribute<string|null, string|null>
     */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => VietText::phone($value));
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return HasMany<DebtEntry, $this> */
    public function debtEntries(): HasMany
    {
        return $this->hasMany(DebtEntry::class);
    }

    /**
     * Đơn ghi nợ gần nhất: đơn mới nhất của khách còn phần ghi nợ.
     *
     * @return HasOne<Sale, $this>
     */
    public function lastDebtSale(): HasOne
    {
        return $this->hasOne(Sale::class)->ofMany(
            ['created_at' => 'max', 'id' => 'max'],
            fn ($q) => $q->where('debt_amount', '>', 0),
        );
    }

    /**
     * Lần thu nợ gần nhất còn hiệu lực (chưa bị đảo).
     *
     * @return HasOne<DebtCollection, $this>
     */
    public function lastCollection(): HasOne
    {
        return $this->hasOne(DebtCollection::class)->ofMany(
            ['created_at' => 'max', 'id' => 'max'],
            fn ($q) => $q->whereNull('reversed_at'),
        );
    }
}
