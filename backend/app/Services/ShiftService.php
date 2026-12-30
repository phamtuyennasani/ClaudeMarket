<?php

namespace App\Services;

use App\Enums\ShiftExpenseKind;
use App\Enums\ShiftMode;
use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\Sale;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ca làm việc của vựa. Mỗi vựa luôn có đúng một ca đang mở:
 * chốt ca nào thì ca kế tiếp tự mở ngay. Ca mang ngày lúc mở cho tới khi chốt,
 * dù giao dịch đầu tiên tới hôm sau mới có.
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

        return $query->first() ?? $this->open($stall);
    }

    /**
     * Ngày bán và loại ca của một thời điểm.
     *
     * @return array{0: CarbonImmutable, 1: ShiftSlot}
     */
    private function slotAt(Stall $stall, CarbonImmutable $at): array
    {
        $day = $at->subMinutes(MarketSettings::minutes('rollover_time'))->startOfDay();

        if ($stall->shiftModeOn($day) === ShiftMode::One) {
            return [$day, ShiftSlot::Full];
        }

        $nightStart = $day->addMinutes(MarketSettings::minutes('night_start_time'));

        return [$day, $at->greaterThanOrEqualTo($nightStart) ? ShiftSlot::Night : ShiftSlot::Morning];
    }

    /** Loại ca đầu tiên của một ngày bán. */
    private static function firstSlot(Stall $stall, CarbonImmutable $day): ShiftSlot
    {
        return $stall->shiftModeOn($day) === ShiftMode::One ? ShiftSlot::Full : ShiftSlot::Morning;
    }

    private static function isAfter(CarbonImmutable $day, ShiftSlot $slot, Shift $shift): bool
    {
        return [$day->toDateString(), $slot->order()] > [$shift->day()->toDateString(), $shift->slot->order()];
    }

    /**
     * Các ca đã có giao dịch: nhận hàng, đơn bán, thu nợ hoặc khách trả hàng.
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

    /** Ca sẽ tự mở nếu chốt ca đang mở lúc này, chưa lưu; để app ghi ở hộp xác nhận chốt ca. */
    public function upcoming(Stall $stall): Shift
    {
        [$day, $slot] = $this->nextSlot($stall);

        return new Shift(['stall_id' => $stall->id, 'work_date' => $day->toDateString(), 'slot' => $slot]);
    }

    /**
     * Ngày và loại của ca sắp mở: ca ứng với giờ lúc này; ca đó đã có rồi thì lấy ca kế tiếp.
     * Vựa 1 ca lấy ngày lịch hôm nay, hoặc ngày sau ca gần nhất.
     *
     * @return array{0: CarbonImmutable, 1: ShiftSlot}
     */
    private function nextSlot(Stall $stall): array
    {
        $last = Shift::query()->where('stall_id', $stall->id)->orderByDesc('work_date')->orderByDesc('id')->first();
        [$day, $slot] = $this->slotAt($stall, MarketTime::now());

        if ($slot === ShiftSlot::Full) {
            $day = MarketTime::today();
            $day = $last === null ? $day : $day->max($last->day()->addDay());

            return [$day, self::firstSlot($stall, $day)];
        }

        if ($last === null || self::isAfter($day, $slot, $last)) {
            return [$day, $slot];
        }

        if ($last->slot === ShiftSlot::Morning) {
            return [$last->day(), ShiftSlot::Night];
        }

        $day = $last->day()->addDay();

        return [$day, self::firstSlot($stall, $day)];
    }

    /**
     * Đổi số ca mỗi ngày của vựa. Có hiệu lực từ ngày bán sau ca đang mở, để không có ngày nào vừa có
     * ca cả ngày vừa có ca sáng, ca tối. Chưa tới ngày đó mà đổi lại thì coi như hủy lần đổi.
     */
    public function changeMode(Stall $stall, User $user, ShiftMode $mode): Stall
    {
        return DB::transaction(function () use ($stall, $user, $mode) {
            $stall = Stall::query()->whereKey($stall->id)->lockForUpdate()->firstOrFail();

            if ($stall->shift_mode === $mode) {
                return $stall;
            }

            $open = $this->current($stall, lock: true);
            $before = $stall->shift_mode;
            $from = $this->modePending($stall, $open) ? null : $this->sellingDay($stall, $open)->addDay();

            $stall->forceFill(['shift_mode' => $mode, 'shift_mode_from' => $from?->toDateString()])->save();

            Activity::log($stall->id, $user, 'stall.shift_mode_changed', $stall, ['shift_mode' => $mode->value, 'from' => $from?->toDateString()],
                $stall->code.', '.$stall->name, $before->label(),
                $from === null ? $mode->label().', hủy lần đổi trước' : $mode->label().', từ ngày '.$from->format('d/m'));

            return $stall;
        });
    }

    /** Lần đổi số ca gần nhất còn chưa tới ngày áp dụng. */
    public function modePending(Stall $stall, ?Shift $open): bool
    {
        return $stall->shift_mode_from !== null
            && $stall->shift_mode_from->toDateString() > $this->sellingDay($stall, $open)->toDateString();
    }

    /** Ngày bán hiện tại của vựa: theo giờ lúc này, hoặc ngày của ca đang mở nếu ca đó đã sang ngày sau. */
    public function sellingDay(Stall $stall, ?Shift $open): CarbonImmutable
    {
        [$day] = $this->slotAt($stall, MarketTime::now());

        return $open === null ? $day : $day->max($open->day());
    }

    private function open(Stall $stall): Shift
    {
        [$day, $slot] = $this->nextSlot($stall);

        try {
            return Shift::create([
                'stall_id' => $stall->id,
                'work_date' => $day->toDateString(),
                'slot' => $slot,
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
     * Các đơn của ca còn món chưa chốt giá (0đ), cũ trước. Ca đã chốt thì không sửa đơn được nữa nên phải nhập
     * giá hết các đơn này rồi mới chốt ca được.
     *
     * @return Collection<int, Sale>
     */
    public function unpricedSales(Shift $shift): Collection
    {
        return Sale::query()
            ->where('shift_id', $shift->id)
            ->whereHas('unpricedLines')
            ->with(['customer', 'unpricedLines.product'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Chốt ca đang mở: so số đếm với sổ, ghi hao hụt, ghi các khoản vựa chi trong ca,
     * khóa số liệu ca và mở ca kế. Tiền vựa nộp về thương lái là tiền đã thu trừ tổng chi.
     *
     * @param  array<int, array{lot_id: int, book_qty: int|float|string, counted_qty: int|float|string, note?: string|null}>  $lines
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     * @param  int|null  $shiftId  Ca người chốt đang xem; khác ca đang mở (máy khác vừa chốt) thì không chốt.
     * @param  string|null  $note  Ghi chú của vựa cho cả ca, rỗng là không ghi. Null (app bản cũ, thương lái chốt
     *                             thay) thì giữ ghi chú vựa đã lưu nháp.
     * @return array{closed: Shift, next: Shift}
     */
    public function close(Stall $stall, User $user, array $lines, array $expenses = [], ?int $shiftId = null, ?string $note = null): array
    {
        $expenseRows = self::expenseRows($expenses);

        return DB::transaction(function () use ($stall, $user, $lines, $expenseRows, $shiftId, $note) {
            $shift = $this->current($stall, lock: true);

            if ($shiftId !== null && $shiftId !== $shift->id) {
                throw DomainException::conflict(
                    'Ca này đã được chốt ở máy khác. Tải lại để xem ca đang mở.',
                    'SHIFT_ALREADY_CLOSED',
                    ['current_shift_id' => $shift->id],
                );
            }

            // Mỗi ca chỉ chốt một lần, từ lúc tới hạn: ca cả ngày thì từ sáng mai, ca sáng và ca tối thì từ gần hết ca.
            if (! $shift->isDue()) {
                $due = $shift->dueAt();

                throw DomainException::conflict(
                    $shift->slot === ShiftSlot::Full
                        ? sprintf('%s chốt được từ ngày %s. Mỗi ngày vựa chỉ chốt ca một lần.', $shift->label(), $due->format('d/m'))
                        : sprintf('%s chốt được từ %s ngày %s.', $shift->label(), $due->format('H:i'), $due->format('d/m')),
                    'SHIFT_NOT_DUE',
                    ['work_date' => $shift->work_date->format('Y-m-d'), 'due_at' => MarketTime::iso($due)],
                );
            }

            $unpriced = $this->unpricedSales($shift);

            if ($unpriced->isNotEmpty()) {
                throw DomainException::conflict(
                    sprintf(
                        'Còn %d đơn chưa chốt giá: %s%s. Nhập giá bán rồi mới chốt ca được, vì chốt xong không sửa đơn được nữa.',
                        $unpriced->count(),
                        $unpriced->take(3)->pluck('code')->implode(', '),
                        $unpriced->count() > 3 ? sprintf(' và %d đơn khác', $unpriced->count() - 3) : '',
                    ),
                    'SALES_UNPRICED',
                    ['sales' => $unpriced->map(fn (Sale $s): array => Present::unpricedSale($s))->all()],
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

            // Hàng hư đã bỏ khi phân lại hàng trong ca cũng là hao hụt của ca; tồn trên sổ lúc này đã trừ rồi.
            $shrinkTotal = Qty::milli(LotRepack::query()->where('shift_id', $shift->id)->sum('spoiled_qty'));

            foreach ($lots as $lot) {
                $line = $input->get($lot->id);
                if ($line === null) {
                    continue;
                }

                $book = $lot->remaining_qty;
                $counted = Qty::milli($line['counted_qty']);

                if ($counted < 0 || $counted > $book) {
                    throw DomainException::invalid(
                        sprintf('%s: số đếm phải từ 0 tới tồn trên sổ. Nếu thừa hàng, báo thương lái điều chỉnh tồn.', $lot->productLabel()),
                        'COUNT_OUT_OF_RANGE',
                        ['lot_id' => $lot->id, 'book_qty' => Qty::num($book)],
                    );
                }

                $shrink = $book - $counted;
                $lotNote = isset($line['note']) && trim((string) $line['note']) !== '' ? trim((string) $line['note']) : null;

                if ($shrink > 0 && $lotNote === null) {
                    throw DomainException::invalid(
                        sprintf('%s: lô có hao hụt thì phải ghi chú.', $lot->productLabel()),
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
                    'note' => $lotNote,
                ]);

                if ($shrink > 0) {
                    $this->stock->adjust($lot, -$shrink, StockMovementType::Shrinkage, $shift, $user, $shift, $lotNote);
                    $shrinkTotal += $shrink;
                }
            }

            foreach ($expenseRows as $i => $row) {
                ShiftExpense::create($row + ['shift_id' => $shift->id, 'sort_order' => $i]);
            }

            $stats = $this->metrics->forShift($shift);
            $expensesTotal = array_sum(array_column($expenseRows, 'amount'));
            $closeNote = self::closeNote($shift, $note);

            $shift->forceFill([
                'status' => ShiftStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'orders_count' => $stats['orders_count'],
                'revenue' => $stats['revenue'],
                'collected' => $stats['collected'],
                'expenses_total' => $expensesTotal,
                'shrink_qty' => $shrinkTotal,
                'close_note' => $closeNote,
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
                'close_note' => $closeNote,
                'next_shift_id' => $next->id,
            ], $shift->shortLabel(), 'Đang mở', $shrinkTotal > 0
                ? 'Đã chốt, hao hụt '.rtrim(rtrim(number_format($shrinkTotal / Qty::SCALE, 3, ',', '.'), '0'), ',')
                : 'Đã chốt');

            // Vựa tự chốt thì báo thương lái để nhận tiền và xác nhận. Thương lái chốt thay thì chính họ đã biết.
            if ($user->isStallStaff()) {
                Notifier::wholesaler($stall->id, 'shift.closed', 'Vựa đã chốt ca', sprintf(
                    '%s: %s đã chốt, %stiền nộp về thương lái %s. Chờ xác nhận.%s',
                    $stall->name,
                    lcfirst($shift->label()),
                    $expensesTotal > 0 ? 'chi '.self::money($expensesTotal).', ' : '',
                    self::money($shift->dueAmount()),
                    // Kèm ghi chú của vựa để thương lái đọc ngay, trang chi tiết ca có đủ cả đoạn.
                    $closeNote === null ? '' : ' Ghi chú của vựa: '.Str::limit($closeNote, 300),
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
            ], $shift->shortLabel(), 'Chờ xác nhận', $result);

            Notifier::stall($shift->stall_id, 'shift.confirmed', 'Thương lái đã xác nhận ca', sprintf(
                '%s: thương lái đã nhận %s%s.',
                $shift->label(),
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
     * Ghi chú chốt ca lưu cùng bản nháp; null (app bản cũ không gửi) thì giữ ghi chú đang có.
     *
     * @param  array<int, array{kind: string, name?: string|null, amount: int|string, note?: string|null}>  $expenses
     */
    public function saveExpenseDraft(Stall $stall, User $user, array $expenses, ?string $note = null): Shift
    {
        $rows = self::draftRows($expenses);

        return DB::transaction(function () use ($stall, $user, $rows, $note) {
            $shift = $this->current($stall, lock: true);

            $shift->forceFill([
                'close_note' => self::closeNote($shift, $note),
                'expense_draft' => $rows,
                'expense_draft_at' => now(),
                'expense_draft_by' => $user->id,
            ])->save();

            return $shift->setRelation('draftSaver', $user);
        });
    }

    /** Ghi chú chốt ca sẽ lưu: chữ vừa gửi (rỗng là bỏ), không gửi thì giữ ghi chú đang có của ca. */
    private static function closeNote(Shift $shift, ?string $note): ?string
    {
        if ($note === null) {
            return $shift->close_note;
        }

        $note = trim($note);

        return $note === '' ? null : $note;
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
