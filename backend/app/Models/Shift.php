<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Enums\ShiftStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ShiftStatus::class,
            'work_date' => 'date',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'order_seq' => 'integer',
            'orders_count' => 'integer',
            'revenue' => 'integer',
            'collected' => 'integer',
            'expenses_total' => 'integer',
            'expense_draft' => 'array',
            'expense_draft_at' => 'datetime',
            'shrink_qty' => QtyCast::class,
            'confirmed_at' => 'datetime',
            'received_amount' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftStatus::Open;
    }

    /** Ca đã chốt và đang chờ thương lái nhận tiền, xác nhận. */
    public function isPendingConfirm(): bool
    {
        return ! $this->isOpen() && $this->confirmed_at === null;
    }

    /**
     * Tiền vựa phải nộp về thương lái (tiền báo cáo): tiền đã thu của ca trừ tổng chi vựa ghi lúc chốt.
     * Âm khi vựa chi nhiều hơn tiền thu được. Chỉ có nghĩa với ca đã chốt.
     */
    public function dueAmount(): int
    {
        return (int) $this->collected - (int) $this->expenses_total;
    }

    /** Tổng các khoản chi vựa đã lưu nháp cho ca (nút "Lưu nháp" ở màn chốt ca), 0 khi chưa lưu. */
    public function draftExpensesTotal(): int
    {
        return array_sum(array_map(fn ($row): int => (int) ($row['amount'] ?? 0), (array) $this->expense_draft));
    }

    /**
     * Tiền vựa đã chi trong ca: ca đã chốt là tổng chi ghi lúc chốt, ca đang mở là các khoản đã lưu nháp
     * (tạm tính, như doanh thu của ca đang mở).
     */
    public function spentAmount(): int
    {
        return $this->isOpen() ? $this->draftExpensesTotal() : (int) $this->expenses_total;
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Người bấm "Lưu nháp" khoản chi lần gần nhất.
     *
     * @return BelongsTo<User, $this>
     */
    public function draftSaver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expense_draft_by');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<ShiftExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(ShiftExpense::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ShiftCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(ShiftCount::class);
    }
}
