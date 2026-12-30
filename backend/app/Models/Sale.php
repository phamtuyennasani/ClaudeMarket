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
        'revision' => 0,
        'cash_refund_amount' => 0,
    ];

    /**
     * Phần của một đơn đã trả bằng chuyển khoản. Sửa giảm đơn chuyển khoản thì vựa trả lại tiền mặt, tiền ngân hàng đã
     * nhận vẫn còn đủ, nên cộng lại phần đã trả; phần đó tự trừ vào tiền mặt (tiền đã thu trừ chuyển khoản).
     */
    public const TRANSFER_PAID_SQL = "CASE WHEN payment_method = 'transfer' THEN paid_amount + cash_refund_amount ELSE 0 END";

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
            'cash_refund_amount' => 'integer',
            'returned_amount' => 'integer',
            'revision' => 'integer',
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

    /**
     * Các dòng chưa chốt giá (0đ), xem {@see SaleLine::scopeUnpriced()}.
     *
     * @return HasMany<SaleLine, $this>
     */
    public function unpricedLines(): HasMany
    {
        return $this->hasMany(SaleLine::class)->unpriced();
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
     * Ảnh chứng minh thanh toán vựa thêm ở app, cũ trước.
     *
     * @return HasMany<PaymentProof, $this>
     */
    public function proofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class)->orderBy('id');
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
