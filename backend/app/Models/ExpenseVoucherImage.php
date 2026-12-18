<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một ảnh chứng từ của phiếu chi, nằm ở ổ riêng tư như ảnh phiếu nhập.
 *
 * @property int $id
 * @property int $expense_voucher_id
 * @property string $disk
 * @property string $path
 * @property string|null $original_name
 */
class ExpenseVoucherImage extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<ExpenseVoucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(ExpenseVoucher::class, 'expense_voucher_id');
    }
}
