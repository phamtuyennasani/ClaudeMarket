<?php

namespace App\Services\Crm;

use App\Enums\ReceiptStatus;
use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Shift;
use App\Models\User;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use Illuminate\Database\Eloquent\Builder;

/**
 * Các việc đang chờ của thương lái, dùng chung cho Tổng quan, số đếm ở thanh bên và các lệnh nhắc theo lịch.
 *
 * Năm nhóm phiếu:
 * - waiting: đã gửi, chờ vựa nhận.
 * - short: vựa nhận thiếu, chờ thương lái xác nhận.
 * - over: vựa nhận dư so với phiếu, chờ thương lái lập phiếu cho phần dư hoặc bỏ qua.
 * - bao_overdue: đã quá hạn mà còn lô chưa có giá cho lái.
 * - missing_cost: còn lô đã có giá cho lái nhưng chưa có giá vốn. Chỉ người được xem giá vốn mới thấy.
 *
 * Giá tính theo lô, giống app vựa: dòng không nhận được hàng thì không có lô và không cần giá.
 */
class TodoService
{
    public const GROUPS = ['waiting', 'short', 'over', 'bao_overdue', 'missing_cost'];

    /**
     * Phiếu thuộc một nhóm việc. Không truyền $user thì lấy mọi vựa và bỏ qua quyền, dành cho lệnh chạy theo lịch.
     *
     * @return Builder<Receipt>
     */
    public function receiptQuery(string $group, ?User $user = null): Builder
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new \InvalidArgumentException('Nhóm việc đang chờ không hợp lệ.');
        }

        $query = Receipt::query();

        if ($user !== null) {
            if (! in_array($group, $this->groupsFor($user), true)) {
                return $query->whereRaw('1 = 0');
            }

            CrmAccess::scope($query, $user);
        }

        return match ($group) {
            'waiting' => $query->where('status', ReceiptStatus::Waiting),
            'short' => $query->where('status', ReceiptStatus::Short),
            'over' => $query
                ->whereIn('status', [ReceiptStatus::Short, ReceiptStatus::Received])
                ->whereHas('lines', fn (Builder $lines) => $this->constrainLines($lines, 'over')),
            'bao_overdue' => $this->missingBao($query)->where('bao_price_due_at', '<', MarketTime::now()->utc()),
            default => $query
                ->whereIn('status', [ReceiptStatus::Short, ReceiptStatus::Received])
                ->whereHas('lines', fn (Builder $lines) => $this->constrainLines($lines, 'missing_cost')),
        };
    }

    /**
     * Phiếu còn lô thiếu giá cho lái và hôm nay là ngày đến hạn, để nhắc vựa.
     *
     * @return Builder<Receipt>
     */
    public function baoDueToday(): Builder
    {
        $today = MarketTime::today();

        return $this->missingBao(Receipt::query())
            ->where('bao_price_due_at', '>=', $today->utc())
            ->where('bao_price_due_at', '<', $today->addDay()->utc());
    }

    /**
     * Ca còn mở đã tới hạn chốt và có giao dịch. Ca của hôm qua tới hạn từ giờ ghi trong cài đặt $setting
     * của hôm nay, ca cũ hơn thì đã tới hạn từ những hôm trước. Ca sáng của vựa 2 ca tới hạn ngay trong ngày,
     * theo giờ nhắc riêng của ca sáng. Ca rỗng không tính.
     *
     * @param  string  $setting  "close_remind_time" khi nhắc vựa, "close_alert_time" khi báo thương lái và hiện ở Tổng quan.
     * @return Builder<Shift>
     */
    public function dueShifts(string $setting, ?User $user = null): Builder
    {
        $today = MarketTime::today();
        $before = $this->reachedTime($setting) ? $today : $today->subDay();
        // Giờ nhắc đặt sớm hơn lúc ca tối chốt được thì ca tối đợi tới lúc đó.
        $nightClosable = MarketTime::now()->greaterThanOrEqualTo(ShiftSlot::Night->dueAt($today->subDay()));
        $nightBefore = $nightClosable ? $before : $today->subDay();
        $morningSetting = $setting === 'close_remind_time' ? 'morning_remind_time' : 'morning_alert_time';
        $morningBefore = $this->reachedTime($morningSetting) ? $today->addDay() : $today;

        $query = ShiftService::withTransactionsQuery()
            ->where('status', ShiftStatus::Open)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('slot', ShiftSlot::Full)->whereDate('work_date', '<', $before->toDateString()))
                ->orWhere(fn (Builder $q) => $q->where('slot', ShiftSlot::Night)->whereDate('work_date', '<', $nightBefore->toDateString()))
                ->orWhere(fn (Builder $q) => $q->where('slot', ShiftSlot::Morning)->whereDate('work_date', '<', $morningBefore->toDateString())));

        if ($user === null) {
            return $query;
        }

        return CrmAccess::canView($user, 'shifts') ? CrmAccess::scope($query, $user) : $query->whereRaw('1 = 0');
    }

    /**
     * Ca đã chốt, chờ thương lái nhận tiền và xác nhận. Không truyền $user thì lấy mọi vựa.
     *
     * @return Builder<Shift>
     */
    public function unconfirmedShifts(?User $user = null): Builder
    {
        $query = Shift::query()->where('status', ShiftStatus::Closed)->whereNull('confirmed_at');

        if ($user === null) {
            return $query;
        }

        return CrmAccess::canView($user, 'shifts') ? CrmAccess::scope($query, $user) : $query->whereRaw('1 = 0');
    }

    /** Giờ nghiệp vụ hiện tại đã tới giờ ghi trong một cài đặt dạng HH:MM chưa. */
    public function reachedTime(string $setting): bool
    {
        $now = MarketTime::now();

        return $now->hour * 60 + $now->minute >= MarketSettings::minutes($setting);
    }

    /**
     * Số việc của từng nhóm mà người dùng được thấy, đếm thẳng trong SQL.
     *
     * @return array<string, int>
     */
    public function counts(User $user): array
    {
        $counts = [];

        foreach ($this->groupsFor($user) as $group) {
            $counts[$group] = $this->receiptQuery($group, $user)->count();
        }

        if (CrmAccess::canView($user, 'shifts')) {
            $counts['unclosed_shifts'] = $this->dueShifts('close_alert_time', $user)->count();
            $counts['unconfirmed_shifts'] = $this->unconfirmedShifts($user)->count();
        }

        return $counts;
    }

    /**
     * Danh sách việc của từng nhóm mà người dùng được thấy, cũ nhất trước.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function lists(User $user): array
    {
        $groups = [];

        foreach ($this->groupsFor($user) as $group) {
            $groups[$group] = $this->receiptQuery($group, $user)
                ->with('stall:id,code,name')
                ->withCount(['lines as todo_lines_count' => fn (Builder $lines) => $this->constrainLines($lines, $group)])
                ->orderBy('id')
                ->get()
                ->map(fn (Receipt $receipt): array => [
                    'id' => $receipt->id,
                    'code' => $receipt->code,
                    'status' => $receipt->status->value,
                    'stall' => $receipt->stall->only(['id', 'code', 'name']),
                    'lines_count' => (int) $receipt->getAttribute('todo_lines_count'),
                    'age_days' => MarketTime::ageDays($receipt->received_at ?? $receipt->sent_at ?? $receipt->created_at),
                ])->all();
        }

        if (CrmAccess::canView($user, 'shifts')) {
            $groups['unclosed_shifts'] = $this->dueShifts('close_alert_time', $user)
                ->with('stall:id,code,name')
                ->orderBy('work_date')
                ->orderBy('id')
                ->get()
                ->map(fn (Shift $shift): array => [
                    'id' => $shift->id,
                    'stall' => $shift->stall->only(['id', 'code', 'name']),
                    'work_date' => $shift->work_date->format('Y-m-d'),
                    'label' => $shift->shortLabel(),
                    'age_days' => MarketTime::ageDays($shift->work_date),
                ])->all();

            $groups['unconfirmed_shifts'] = $this->unconfirmedShifts($user)
                ->with('stall:id,code,name')
                ->orderBy('work_date')
                ->orderBy('id')
                ->get()
                ->map(fn (Shift $shift): array => [
                    'id' => $shift->id,
                    'stall' => $shift->stall->only(['id', 'code', 'name']),
                    'work_date' => $shift->work_date->format('Y-m-d'),
                    'label' => $shift->shortLabel(),
                    'due_amount' => $shift->dueAmount(),
                    'closed_at' => MarketTime::iso($shift->closed_at),
                ])->all();
        }

        return $groups;
    }

    /**
     * Các nhóm phiếu người dùng được thấy: phải xem được Phiếu nhập, nhóm thiếu giá vốn cần thêm quyền giá vốn.
     *
     * @return array<int, string>
     */
    public function groupsFor(User $user): array
    {
        if (! CrmAccess::canView($user, 'receipts')) {
            return [];
        }

        return CrmAccess::seesCost($user) ? self::GROUPS : array_values(array_diff(self::GROUPS, ['missing_cost']));
    }

    /**
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    private function missingBao(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [ReceiptStatus::Short, ReceiptStatus::Received])
            ->whereHas('lines', fn (Builder $lines) => $this->constrainLines($lines, 'bao_overdue'));
    }

    /**
     * Thu hẹp truy vấn dòng hàng về những dòng làm phiếu rơi vào nhóm.
     *
     * @param  Builder<ReceiptLine>  $lines
     */
    private function constrainLines(Builder $lines, string $group): void
    {
        match ($group) {
            'short' => $lines->whereColumn('receipt_lines.received_qty', '<', 'receipt_lines.expected_qty'),
            'over' => $lines->where('receipt_lines.over_qty', '>', 0)->whereNull('receipt_lines.over_resolved_at'),
            'bao_overdue' => $lines->whereHas('lot', fn (Builder $lot) => $lot->whereNull('bao_price')),
            'missing_cost' => $lines->whereHas('lot', fn (Builder $lot) => $lot->whereNotNull('bao_price')->whereNull('cost_price')),
            default => null,
        };
    }
}
