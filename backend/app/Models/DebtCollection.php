<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DebtCollection extends Model
{
    protected $guarded = [];

    /** Giống mặc định của cột, để lần thu vừa tạo (chưa đọc lại) cũng có hình thức trả. */
    protected $attributes = [
        'payment_method' => 'cash',
    ];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'amount' => 'integer',
            'payment_method' => PaymentMethod::class,
            'reversed_at' => 'datetime',
            'offline_at' => 'datetime',
        ];
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    /** Thương lái thu trực tiếp trên CRM: tiền về thương lái, lần thu không thuộc ca nào của vựa. */
    public function isByWholesaler(): bool
    {
        return $this->shift_id === null;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /** Tiền chuyển khoản ngân hàng báo về có mã của lần thu này. @return HasMany<BankTransfer, $this> */
    public function bankTransfers(): HasMany
    {
        return $this->hasMany(BankTransfer::class, 'debt_collection_id');
    }

    /**
     * Ảnh chứng minh thanh toán vựa thêm ở app, cũ trước.
     *
     * @return HasMany<PaymentProof, $this>
     */
    public function proofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class, 'debt_collection_id')->orderBy('id');
    }
}
