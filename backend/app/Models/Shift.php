<?php

namespace App\Models;

use App\Casts\QtyCast;
use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $guarded = [];

    protected $attributes = ['slot' => 'full'];

    protected function casts(): array
    {
        return [
            'status' => ShiftStatus::class,
            'work_date' => 'date',
            'slot' => ShiftSlot::class,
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

    /** "Ca ngày 15/12", "Ca sáng 15/12", "Ca tối 15/12". Giữa câu thì dùng lcfirst(). */
    public function label(): string
    {
        return $this->slot->label().' '.$this->work_date->format('d/m');
    }

    /** Tên gọn: ca cả ngày là "Ca 15/12", ca sáng và ca tối như label(). */
    public function shortLabel(): string
    {
        return $this->slot === ShiftSlot::Full ? 'Ca '.$this->work_date->format('d/m') : $this->label();
    }

    /** 00:00 của ngày ca, theo giờ nghiệp vụ. */
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->work_date->format('Y-m-d'), MarketTime::tz());
    }

    public function dueAt(): CarbonImmutable
    {
        return $this->slot->dueAt($this->day());
    }

    /** Ca còn mở và đã tới lúc chốt được. */
    public function isDue(): bool
    {
        return $this->isOpen() && MarketTime::now()->greaterThanOrEqualTo($this->dueAt());
    }

    /** Số ngày lịch đã trễ kể từ ngày chốt được: ca ngày 08/12 thì cả ngày 09/12 là 0, sang ngày 10/12 là 1. */
    public function lateDays(): int
    {
        return max(MarketTime::ageDays($this->dueAt()), 0);
    }

    /**
     * Số thứ tự trong mã đơn, mã thu nợ. Mã chỉ ghi ngày nên ca tối đếm tiếp số của ca sáng cùng ngày
     * (ca sáng có 42 đơn thì đơn đầu ca tối là 043); $seq vẫn là số thứ tự riêng trong ca.
     *
     * @param  'order_seq'|'collection_seq'  $column
     */
    public function codeNumber(int $seq, string $column): int
    {
        if ($this->slot === ShiftSlot::Full) {
            return $seq;
        }

        return $seq + (int) self::query()
            ->where('stall_id', $this->stall_id)
            ->whereDate('work_date', $this->work_date->format('Y-m-d'))
            ->whereKeyNot($this->id)
            ->sum($column);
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

    /**
     * Các lần phân lại hàng trong ca có bỏ hàng hư.
     *
     * @return HasMany<LotRepack, $this>
     */
    public function spoils(): HasMany
    {
        return $this->hasMany(LotRepack::class)->where('spoiled_qty', '>', 0)->orderBy('id');
    }

    /** @return HasMany<ShiftCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(ShiftCount::class);
    }
}
