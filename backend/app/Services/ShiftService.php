<?php

namespace App\Services;

use App\Enums\ShiftExpenseKind;
use App\Enums\ShiftStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\ShiftCount;
use App\Models\ShiftExpense;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Ca làm việc của vựa. Mỗi vựa luôn có đúng một ca đang mở:
 * chốt ca nào thì ca kế tiếp tự mở ngay.
 */
class ShiftService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly MetricsService $metrics,
    ) {}

    /**
     * Ca đang mở của vựa. Khi $lock bật, phải gọi bên trong transaction:
     * khóa dòng ca để xếp hàng các lệnh ghi của cùng một vựa.
     */
    public function current(Stall $stall, bool $lock = false): Shift
    {
        $query = Shift::query()
            ->where('stall_id', $stall->id)
            ->where('status', ShiftStatus::Open)
            ->orderByDesc('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        $shift = $query->first() ?? $this->open($stall);

        return $lock ? $this->redateIfEmpty($shift) : $shift;
    }

    /**
     * Vựa nghỉ bán rồi bán lại: ca rỗng còn mang ngày cũ thì lấy ngày của giao dịch đầu tiên,
     * tính theo giờ chuyển ngày (giao dịch trước giờ đó thuộc ngày hôm trước).
     */
    private function redateIfEmpty(Shift $shift): Shift
    {
        $businessDate = MarketTime::now()->subMinutes(MarketSettings::minutes('rollover_time'))->startOfDay();
        $current = CarbonImmutable::parse($shift->work_date->format('Y-m-d'), MarketTime::tz());

        if (! $current->lessThan($businessDate) || $this->hasTransactions($shift)) {
            return $shift;
        }

        $taken = Shift::query()
            ->where('stall_id', $shift->stall_id)
            ->whereDate('work_date', $businessDate->toDateString())
            ->exists();

        if (! $taken) {
            $shift->forceFill(['work_date' => $businessDate->toDateString()])->save();
        }

        return $shift;
    }

    /** Ca đã có giao dịch: nhận hàng, đơn bán, thu nợ hoặc khách trả hàng. */
    public function hasTransactions(Shift $shift): bool
    {
        return self::withTransactionsQuery()->whereKey($shift->id)->exists();
    }

    /**
     * Cùng tiêu chí với hasTransactions, lọc nhiều ca trong một truy vấn.
     *
     * @return Builder<Shift>
     */
    public static function withTransactionsQuery(): Builder
    {
        return Shift::query()->where(fn ($q) => $q
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('stock_movements')
                ->whereColumn('stock_movements.shift_id', 'shifts.id')->where('type', '!=', StockMovementType::Adjustment->value))
            ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('debt_entries')->whereColumn('debt_entries.shift_id', 'shifts.id')));
    }

    private function open(Stall $stall): Shift
    {
        $date = MarketTime::today();
        $last = Shift::query()->where('stall_id', $stall->id)->max('work_date');

        if ($last !== null) {
            $next = CarbonImmutable::parse(substr((string) $last, 0, 10), MarketTime::tz())->addDay();

            if ($next->greaterThan($date)) {
                $date = $next;
            }
        }

        try {
            return Shift::create([
                'stall_id' => $stall->id,
                'work_date' => $date->toDateString(),
                'status' => ShiftStatus::Open,
                'opened_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Hai máy cùng mở ca đầu tiên: dùng ca máy kia vừa tạo.
            return Shift::query()
                ->where('stall_id', $stall->id)
                ->where('status', ShiftStatus::Open)
                ->orderByDesc('id')
                ->firstOrFail();
        }
    }

    /**
     * Chốt ca đang mở: so số đếm với sổ, ghi hao hụt, ghi các khoản vựa chi trong ca,
     * khóa số liệu ca và mở ca kế. Tiền vựa nộp về thương lái là tiền đã thu trừ tổng chi.
     *
     * @param  array<int, array{lot_id: int, book_qty: int|float|string, counted_qty: int|float|string, note?: string|null}>  $lines
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     * @return array{closed: Shift, next: Shift}
     */
    public function close(Stall $stall, User $user, array $lines, array $expenses = []): array
    {
        $expenseRows = self::expenseRows($expenses);

        return DB::transaction(function () use ($stall, $user, $lines, $expenseRows) {
            $shift = $this->current($stall, lock: true);

            // Mỗi vựa mỗi ngày chỉ chốt một lần: ca mang ngày hôm nay thì sáng mai mới chốt.
            if ($shift->work_date->format('Y-m-d') >= MarketTime::today()->toDateString()) {
                throw DomainException::conflict(
                    sprintf(
                        'Ca ngày %s chốt được từ ngày %s. Mỗi ngày vựa chỉ chốt ca một lần.',
                        $shift->work_date->format('d/m'),
                        $shift->work_date->addDay()->format('d/m'),
                    ),
                    'SHIFT_NOT_DUE',
                    ['work_date' => $shift->work_date->format('Y-m-d')],
                );
            }

            $lots = Lot::query()
                ->where('stall_id', $stall->id)
                ->where(function ($q) use ($lines) {
                    $q->where('remaining_qty', '>', 0)
                        ->orWhereIn('id', array_map('intval', array_column($lines, 'lot_id')));
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->with('product')
                ->get()
                ->keyBy('id');

            $input = collect($lines)->keyBy(fn (array $line): int => (int) $line['lot_id']);

            $unknown = $input->keys()->diff($lots->keys());
            if ($unknown->isNotEmpty()) {
                throw DomainException::invalid('Có lô không thuộc vựa này.', 'LOT_NOT_FOUND', ['lot_ids' => $unknown->values()->all()]);
            }

            // Số trên sổ lúc gửi phải đúng bằng số app đã đếm theo, nếu không thì đếm lại.
            $changed = [];
            foreach ($lots as $lot) {
                $line = $input->get($lot->id);
                $seen = $line === null ? null : Qty::milli($line['book_qty']);

                if ($seen !== $lot->remaining_qty && ! ($line === null && $lot->remaining_qty === 0)) {
                    $changed[] = [
                        'lot_id' => $lot->id,
                        'product_name' => $lot->product->name,
                        'book_qty' => Qty::num($lot->remaining_qty),
                        'seen_book_qty' => Qty::num($seen),
                    ];
                }
            }

            if ($changed !== []) {
                throw DomainException::conflict(
                    'Số trên sổ của một số lô đã thay đổi vì có đơn hoặc phiếu mới. Hãy đếm lại các lô này.',
                    'STOCK_CHANGED',
                    ['lots' => $changed],
                );
            }

            $shrinkTotal = 0;

            foreach ($lots as $lot) {
                $line = $input->get($lot->id);
                if ($line === null) {
                    continue;
                }

                $book = $lot->remaining_qty;
                $counted = Qty::milli($line['counted_qty']);

                if ($counted < 0 || $counted > $book) {
                    throw DomainException::invalid(
                        sprintf('%s: số đếm phải từ 0 tới tồn trên sổ. Nếu thừa hàng, báo thương lái điều chỉnh tồn.', $lot->product->name),
                        'COUNT_OUT_OF_RANGE',
                        ['lot_id' => $lot->id, 'book_qty' => Qty::num($book)],
                    );
                }

                $shrink = $book - $counted;
                $note = isset($line['note']) && trim((string) $line['note']) !== '' ? trim((string) $line['note']) : null;

                if ($shrink > 0 && $note === null) {
                    throw DomainException::invalid(
                        sprintf('%s: lô có hao hụt thì phải ghi chú.', $lot->product->name),
                        'SHRINK_NOTE_REQUIRED',
                        ['lot_id' => $lot->id],
                    );
                }

                ShiftCount::create([
                    'shift_id' => $shift->id,
                    'lot_id' => $lot->id,
                    'book_qty' => $book,
                    'counted_qty' => $counted,
                    'shrink_qty' => $shrink,
                    'note' => $note,
                ]);

                if ($shrink > 0) {
                    $this->stock->adjust($lot, -$shrink, StockMovementType::Shrinkage, $shift, $user, $shift, $note);
                    $shrinkTotal += $shrink;
                }
            }

            foreach ($expenseRows as $i => $row) {
                ShiftExpense::create($row + ['shift_id' => $shift->id, 'sort_order' => $i]);
            }

            $stats = $this->metrics->forShift($shift);
            $expensesTotal = array_sum(array_column($expenseRows, 'amount'));

            $shift->forceFill([
                'status' => ShiftStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'orders_count' => $stats['orders_count'],
                'revenue' => $stats['revenue'],
                'collected' => $stats['collected'],
                'expenses_total' => $expensesTotal,
                'shrink_qty' => $shrinkTotal,
                // Khoản chi đã ghi thật ở trên: bỏ nháp.
                'expense_draft' => null,
                'expense_draft_at' => null,
                'expense_draft_by' => null,
            ])->save();

            $next = $this->open($stall);

            Activity::log($stall->id, $user, $user->isStallStaff() ? 'shift.closed' : 'shift.closed_on_behalf', $shift, [
                'orders_count' => $stats['orders_count'],
                'revenue' => $stats['revenue'],
                'collected' => $stats['collected'],
                'expenses_total' => $expensesTotal,
                'due_amount' => $shift->dueAmount(),
                'shrink_qty' => Qty::num($shrinkTotal),
                'next_shift_id' => $next->id,
            ], 'Ca '.$shift->work_date->format('d/m'), 'Đang mở', $shrinkTotal > 0
                ? 'Đã chốt, hao hụt '.rtrim(rtrim(number_format($shrinkTotal / Qty::SCALE, 3, ',', '.'), '0'), ',')
                : 'Đã chốt');

            // Vựa tự chốt thì báo thương lái để nhận tiền và xác nhận. Thương lái chốt thay thì chính họ đã biết.
            if ($user->isStallStaff()) {
                Notifier::wholesaler($stall->id, 'shift.closed', 'Vựa đã chốt ca', sprintf(
                    '%s: ca ngày %s đã chốt, %stiền nộp về thương lái %s. Chờ xác nhận.',
                    $stall->name,
                    $shift->work_date->format('d/m'),
                    $expensesTotal > 0 ? 'chi '.self::money($expensesTotal).', ' : '',
                    self::money($shift->dueAmount()),
                ), ['shift_id' => $shift->id]);
            }

            return ['closed' => $shift, 'next' => $next];
        });
    }

    /**
     * Thương lái xác nhận ca đã chốt: đã nhận tiền vựa nộp và đã đối chiếu số liệu của ca.
     * Tiền phải nộp là tiền đã thu trừ tổng chi, chụp lúc chốt ca. Thực nhận khác số đó thì phải có ghi chú.
     */
    public function confirm(Shift $shift, User $user, int $received, ?string $note): Shift
    {
        return DB::transaction(function () use ($shift, $user, $received, $note) {
            /** @var Shift $shift */
            $shift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($shift->isOpen()) {
                throw DomainException::conflict('Ca này chưa chốt nên chưa xác nhận được.', 'SHIFT_NOT_CLOSED');
            }

            if ($shift->confirmed_at !== null) {
                throw DomainException::conflict('Ca này đã được xác nhận. Tải lại trang để xem.', 'SHIFT_ALREADY_CONFIRMED');
            }

            $due = $shift->dueAmount();
            $diff = $received - $due;
            $note = $note !== null && trim($note) !== '' ? trim($note) : null;

            if ($diff !== 0 && $note === null) {
                throw DomainException::invalid(
                    'Tiền thực nhận khác tiền phải nộp thì phải ghi chú lý do.',
                    'CONFIRM_NOTE_REQUIRED',
                    ['due_amount' => $due, 'received_amount' => $received],
                );
            }

            $shift->forceFill([
                'confirmed_at' => now(),
                'confirmed_by' => $user->id,
                'received_amount' => $received,
                'confirm_note' => $note,
            ])->save();

            $result = match (true) {
                $diff < 0 => 'Đã xác nhận, thiếu '.self::money(-$diff),
                $diff > 0 => 'Đã xác nhận, thừa '.self::money($diff),
                default => 'Đã xác nhận',
            };

            Activity::log($shift->stall_id, $user, 'shift.confirmed', $shift, [
                'due_amount' => $due,
                'received_amount' => $received,
                'diff' => $diff,
                'note' => $note,
            ], 'Ca '.$shift->work_date->format('d/m'), 'Chờ xác nhận', $result);

            Notifier::stall($shift->stall_id, 'shift.confirmed', 'Thương lái đã xác nhận ca', sprintf(
                'Ca ngày %s: thương lái đã nhận %s%s.',
                $shift->work_date->format('d/m'),
                self::money($received),
                match (true) {
                    $diff < 0 => ', thiếu '.self::money(-$diff).' so với tiền phải nộp',
                    $diff > 0 => ', thừa '.self::money($diff).' so với tiền phải nộp',
                    default => ', khớp với tiền phải nộp',
                },
            ), ['shift_id' => $shift->id, 'diff' => $diff]);

            return $shift;
        });
    }

    /**
     * Lưu nháp các khoản chi của ca đang mở, thay cả bản nháp trước. Vựa ghi chi trong ngày mà chưa
     * phải chốt: máy nào mở màn chốt ca cũng điền sẵn bản nháp, lúc chốt mới thành khoản chi của ca.
     *
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     */
    public function saveExpenseDraft(Stall $stall, User $user, array $expenses): Shift
    {
        $rows = self::draftRows($expenses);

        return DB::transaction(function () use ($stall, $user, $rows) {
            $shift = $this->current($stall, lock: true);

            $shift->forceFill([
                'expense_draft' => $rows,
                'expense_draft_at' => now(),
                'expense_draft_by' => $user->id,
            ])->save();

            return $shift->setRelation('draftSaver', $user);
        });
    }

    /**
     * Khoản chi lưu nháp: như lúc chốt nhưng chưa bắt đủ. Khoản cố định để 0 thì bỏ; khoản khác chỉ bỏ khi
     * trống cả tên, số tiền và ghi chú, còn thiếu tên hay số tiền thì vẫn giữ để vựa nhập tiếp.
     *
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     * @return list<array{kind: string, name: string, amount: int, note: string|null}>
     */
    private static function draftRows(array $expenses): array
    {
        $rows = [];

        foreach (array_values($expenses) as $i => $item) {
            $kind = ShiftExpenseKind::tryFrom((string) $item['kind']);
            $amount = (int) $item['amount'];
            $name = trim((string) ($item['name'] ?? ''));
            $note = trim((string) ($item['note'] ?? ''));

            if ($kind === null || $amount < 0) {
                throw DomainException::invalid('Khoản chi không hợp lệ.', 'EXPENSE_INVALID', ['index' => $i]);
            }

            if ($kind->isFixed()) {
                if ($amount === 0) {
                    continue;
                }

                $name = $kind->label();
            } elseif ($name === '' && $amount === 0 && $note === '') {
                continue;
            }

            $rows[] = ['kind' => $kind->value, 'name' => $name, 'amount' => $amount, 'note' => $note === '' ? null : $note];
        }

        return $rows;
    }

    /**
     * Các khoản chi gửi lên lúc chốt ca, theo thứ tự gửi. Khoản cố định (bốc xếp, cước xe, lương)
     * để trống hoặc 0 thì bỏ qua và lấy tên theo loại; khoản khác phải có tên và số tiền lớn hơn 0.
     *
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     * @return list<array{kind: ShiftExpenseKind, name: string, amount: int, note: string|null}>
     */
    private static function expenseRows(array $expenses): array
    {
        $rows = [];

        foreach (array_values($expenses) as $i => $item) {
            $kind = ShiftExpenseKind::tryFrom((string) $item['kind']);
            $amount = (int) $item['amount'];
            $name = trim((string) ($item['name'] ?? ''));
            $note = trim((string) ($item['note'] ?? ''));

            if ($kind === null || $amount < 0) {
                throw DomainException::invalid('Khoản chi không hợp lệ.', 'EXPENSE_INVALID', ['index' => $i]);
            }

            if ($kind->isFixed()) {
                if ($amount === 0) {
                    continue;
                }

                $name = $kind->label();
            } elseif ($name === '') {
                throw DomainException::invalid('Khoản chi khác phải có tên.', 'EXPENSE_NAME_REQUIRED', ['index' => $i]);
            } elseif ($amount === 0) {
                throw DomainException::invalid(sprintf('%s: nhập số tiền đã chi.', $name), 'EXPENSE_AMOUNT_REQUIRED', ['index' => $i]);
            }

            $rows[] = ['kind' => $kind, 'name' => $name, 'amount' => $amount, 'note' => $note === '' ? null : $note];
        }

        return $rows;
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }
}
