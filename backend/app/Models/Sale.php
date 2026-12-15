<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $guarded = [];

    /** Giống mặc định của cột, để đơn vừa tạo (chưa đọc lại) cũng có hình thức trả. */
    protected $attributes = [
        'payment_method' => 'cash',
    ];

    protected function casts(): array
    {
        return [
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'seq' => 'integer',
            'total_amount' => 'integer',
            'paid_amount' => 'integer',
            'debt_amount' => 'integer',
            'cash_given' => 'integer',
            'change_amount' => 'integer',
            'returned_amount' => 'integer',
            'edited_at' => 'datetime',
            'offline_at' => 'datetime',
        ];
    }

    public function hasReturns(): bool
    {
        return $this->returned_amount > 0 || $this->returns()->exists();
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return HasMany<SaleLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<SaleReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /** Tiền chuyển khoản ngân hàng báo về có mã của đơn này. @return HasMany<BankTransfer, $this> */
    public function bankTransfers(): HasMany
    {
        return $this->hasMany(BankTransfer::class);
    }

    /**
     * Lần thu nợ sinh từ đơn: tiền dư lúc thanh toán, hoặc phần cấn nợ cũ khi sửa giảm đơn.
     *
     * @return HasMany<DebtCollection, $this>
     */
    public function debtCollections(): HasMany
    {
        return $this->hasMany(DebtCollection::class);
    }
}
