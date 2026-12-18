<?php

namespace App\Models;

use App\Support\VietText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Một phiếu chi: khoản thương lái đã chi, ghi trên CRM. `created_at` là ngày tạo của phiếu.
 *
 * @property int $id
 * @property string $code
 * @property string $kind
 * @property int $amount
 * @property string|null $note
 */
class ExpenseVoucher extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // Loại chi và ghi chú bỏ dấu, viết thường, để ô tìm gõ "tien xe" vẫn ra "Tiền xe".
        static::saving(function (self $voucher): void {
            $voucher->setAttribute('search_text', VietText::fold($voucher->kind.' '.$voucher->note));
        });
    }

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return HasMany<ExpenseVoucherImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ExpenseVoucherImage::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
