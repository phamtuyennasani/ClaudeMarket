<?php

namespace App\Services\Crm;

use App\Enums\PaymentMethod;
use App\Enums\ShiftExpenseKind;
use App\Enums\ShiftSlot;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\ShiftExpense;
use App\Models\User;
use App\Services\MetricsService;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Số liệu bán hàng của các vựa theo kỳ, dùng chung cho Tổng quan và báo cáo Doanh thu vựa.
 * Kỳ tính theo ngày của ca. Lợi nhuận là lợi nhuận của vựa (doanh thu trừ giá cho lái), không dính giá vốn.
 */
class StallReportService
{
    /** Các chỉ số cộng dồn được qua nhiều ca. */
    private const SUMS = [
        'orders_count', 'revenue',
        // Tiền đã thu (collected) bằng tiền bán hàng (sales_paid) cộng thu nợ cũ (debt_collected), trừ tiền trả lại khách (cash_refunded).
        'collected', 'sales_paid', 'debt_collected', 'cash_refunded',
        // Cùng số tiền đó chia theo hình thức: tiền mặt (cash_collected) và chuyển khoản (transfer_collected); phần
        // chuyển khoản lại chia ra bán mới (sales_paid_transfer) và thu nợ (debt_collected_transfer). Tiền trả lại
        // khách luôn là tiền mặt.
        'cash_collected', 'transfer_collected', 'sales_paid_transfer', 'debt_collected_transfer',
        'new_debt', 'profit', 'lots_missing_bao_price',
    ];

    public function __construct(private readonly MetricsService $metrics) {}

    /**
     * Các ca có ngày nằm trong kỳ, trong phạm vi vựa của người dùng.
     *
     * @return Collection<int, Shift>
     */
    public function shifts(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $stallId = null, ?ShiftSlot $slot = null): Collection
    {
        return CrmAccess::scope(Shift::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->when($slot !== null, fn ($q) => $q->where('slot', $slot))
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $to->toDateString())
            ->with(['stall:id,code,name', 'closer:id,name'])
            ->orderBy('work_date')
            ->orderBy('stall_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Chuỗi doanh thu cho dự báo và cảnh báo. Chỉ đọc đơn và hàng trả của các ca
     * đã giới hạn quyền. Giữ ngày có ca bán 0 đồng, bỏ ngày không có ca.
     *
     * @param  Collection<int, Shift>  $shifts
     * @return list<array{date:string,revenue:int,orders_count:int}>
     */
    public function dailySales(Collection $shifts): array
    {
        if ($shifts->isEmpty()) {
            return [];
        }
        $ids = $shifts->modelKeys();
        $sales = Sale::query()->toBase()->whereIntegerInRaw('shift_id', $ids)
            ->groupBy('shift_id')->selectRaw('shift_id, COUNT(*) as orders_count, SUM(total_amount) as gross')->get()->keyBy('shift_id');
        $returns = SaleReturn::query()->toBase()->whereIntegerInRaw('shift_id', $ids)
            ->groupBy('shift_id')->selectRaw('shift_id, SUM(total_amount) as returned')->get()->keyBy('shift_id');
        $daily = [];
        foreach ($shifts as $shift) {
            $date = $shift->work_date->toDateString();
            $sale = $sales->get($shift->id);
            $daily[$date] ??= ['date' => $date, 'revenue' => 0, 'orders_count' => 0];
            $daily[$date]['revenue'] += (int) ($sale->gross ?? 0) - (int) ($returns->get($shift->id)->returned ?? 0);
            $daily[$date]['orders_count'] += (int) ($sale->orders_count ?? 0);
        }
        ksort($daily);

        return array_values($daily);
    }

    /**
     * Tổng của kỳ và các bảng chia theo ngày, theo vựa, theo loại ca (cả ngày, sáng, tối), theo ca.
     * Có $from và $to thì bảng theo ngày đủ mọi ngày trong kỳ, ngày không bán mang số 0.
     *
     * @param  Collection<int, Shift>  $shifts
     * @return array{totals: array<string, int|float>, by_day: array<int, array<string, mixed>>, by_stall: array<int, array<string, mixed>>, by_slot: array<int, array<string, mixed>>, by_shift: array<int, array<string, mixed>>}
     */
    public function summarize(Collection $shifts, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $stats = $this->metrics->perShift($shifts->modelKeys());
        $salesTransfer = $this->salesTransfer($shifts->modelKeys());
        $zero = array_fill_keys(self::SUMS, 0) + ['shrink_qty' => 0, 'expenses_total' => 0];

        $totals = $zero;
        $byDay = [];
        $byStall = [];
        $bySlot = [];
        $byShift = [];

        for ($day = $from; $day !== null && $to !== null && $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $byDay[$day->toDateString()] = ['date' => $day->toDateString()] + $zero;
        }

        foreach ($shifts as $shift) {
            // Chi phí phát sinh (bốc xếp, cước xe, lương, khoản khác) vựa ghi lúc chốt ca; ca đang mở chưa có.
            $stat = $stats[$shift->id];
            $stat['sales_paid_transfer'] = $salesTransfer[$shift->id] ?? 0;
            $stat['debt_collected_transfer'] = (int) $stat['transfer_collected'] - $stat['sales_paid_transfer'];
            $row = array_intersect_key($stat, array_flip(self::SUMS)) + [
                'shrink_qty' => (int) $shift->shrink_qty,
                'expenses_total' => (int) $shift->expenses_total,
            ];
            $date = $shift->work_date->format('Y-m-d');

            $byDay[$date] ??= ['date' => $date] + $zero;
            $byStall[$shift->stall_id] ??= [
                'stall_id' => $shift->stall_id,
                'stall_code' => $shift->stall->code,
                'stall_name' => $shift->stall->name,
                'shifts_count' => 0,
            ] + $zero;
            $byStall[$shift->stall_id]['shifts_count']++;
            $slot = $shift->slot->value;
            $bySlot[$slot] ??= ['slot' => $slot, 'label' => $shift->slot->label(), 'order' => $shift->slot->order(), 'shifts_count' => 0] + $zero;
            $bySlot[$slot]['shifts_count']++;

            foreach ($row as $key => $value) {
                $totals[$key] += $value;
                $byDay[$date][$key] += $value;
                $byStall[$shift->stall_id][$key] += $value;
                $bySlot[$slot][$key] += $value;
            }

            $byShift[] = [
                'shift_id' => $shift->id,
                'stall_id' => $shift->stall_id,
                'stall_name' => $shift->stall->name,
                'work_date' => $date,
                'label' => $shift->shortLabel(),
                'status' => $shift->status->value,
                'closed_by' => $shift->closer?->name,
                // Thương lái xác nhận ca: tiền phải nộp là tiền đã thu trừ tổng chi của vựa, chụp lúc chốt.
                'confirm_status' => $shift->isOpen() ? null : ($shift->confirmed_at === null ? 'pending' : 'confirmed'),
                'expenses_total' => (int) $shift->expenses_total,
                'due_amount' => $shift->isOpen() ? null : $shift->dueAmount(),
                'received_amount' => $shift->confirmed_at === null ? null : (int) $shift->received_amount,
                'confirm_note' => $shift->confirm_note,
            ] + self::out($row);
        }

        ksort($byDay);
        usort($bySlot, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return [
            'totals' => self::out($totals),
            'by_day' => array_map(self::out(...), array_values($byDay)),
            'by_stall' => array_map(self::out(...), array_values($byStall)),
            'by_slot' => array_map(self::out(...), $bySlot),
            'by_shift' => $byShift,
        ];
    }

    /**
     * Doanh thu, lượng bán và lợi nhuận vựa theo sản phẩm, doanh thu cao trước.
     * Lô chưa có giá cho lái không cộng vào lợi nhuận; missing_bao_price cho biết còn bao nhiêu lô như vậy.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{product_id: int, product_name: string, base_unit: string, revenue: int, base_qty: int|float|null, profit: int|null, missing_bao_price: int}>
     */
    public function byProduct(array $shiftIds): array
    {
        $rows = $this->metrics->lotRows($shiftIds);
        $lots = Lot::query()->whereIn('id', array_unique(array_column($rows, 'lot_id')))->with('product:id,name,base_unit')->get()->keyBy('id');
        $acc = [];

        foreach ($rows as $row) {
            $lot = $lots->get($row['lot_id']);
            if ($lot === null) {
                continue;
            }

            $acc[$lot->product_id] ??= [
                'product_id' => $lot->product_id,
                'product_name' => $lot->product->name,
                'base_unit' => $lot->product->base_unit,
                'revenue' => 0,
                'base_qty' => 0,
                'profit' => null,
                'missing_bao_price' => 0,
            ];
            $acc[$lot->product_id]['revenue'] += $row['amount'];
            $acc[$lot->product_id]['base_qty'] += $row['base_qty'];

            if ($row['profit'] === null) {
                $acc[$lot->product_id]['missing_bao_price']++;
            } else {
                $acc[$lot->product_id]['profit'] = ($acc[$lot->product_id]['profit'] ?? 0) + $row['profit'];
            }
        }

        usort($acc, fn (array $a, array $b): int => [$b['revenue'], $a['product_name']] <=> [$a['revenue'], $b['product_name']]);

        return array_map(fn (array $row): array => ['base_qty' => Qty::num($row['base_qty'])] + $row, $acc);
    }

    /**
     * Một đơn có thể mua cùng mặt hàng từ nhiều lô. Như perShift(), phiếu trả
     * thay đổi lượng bán và doanh thu, không xóa đơn bán ban đầu khỏi số đơn.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{product_id: int, product_name: string, base_unit: string, revenue: int, base_qty: int|float|null, profit: int|null, missing_bao_price: int, orders_count: int}>
     */
    public function byProductWithOrders(array $shiftIds): array
    {
        $products = $this->byProduct($shiftIds);
        if ($products === []) {
            return [];
        }
        $orders = SaleLine::query()->toBase()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereIn('sales.shift_id', $shiftIds)
            ->groupBy('sale_lines.product_id')
            ->selectRaw('sale_lines.product_id, COUNT(DISTINCT sale_lines.sale_id) as order_total')
            ->pluck('order_total', 'product_id');

        return array_map(static fn (array $row): array => $row + [
            'orders_count' => (int) $orders->get($row['product_id'], 0),
        ], $products);
    }

    /**
     * Số đơn, doanh thu và nợ mới theo khách, doanh thu cao trước. Đơn không gắn khách gom vào Khách lẻ.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{customer_id: int|null, customer_name: string, stall_id: int|null, orders_count: int, revenue: int, paid: int, new_debt: int}>
     */
    public function byCustomer(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $sales = Sale::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as c, SUM(total_amount) as t, SUM(paid_amount) as p, SUM(debt_amount) as d')
            ->get();

        $returns = SaleReturn::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as t')
            ->get()
            ->mapWithKeys(fn (\stdClass $row): array => [(int) $row->customer_id => (int) $row->t]);

        $customers = Customer::query()->whereIn('id', $sales->pluck('customer_id')->filter()->all())->get()->keyBy('id');

        return $sales->map(function (\stdClass $row) use ($returns, $customers): array {
            $customer = $row->customer_id === null ? null : $customers->get((int) $row->customer_id);

            return [
                'customer_id' => $customer?->id,
                'customer_name' => $customer === null ? 'Khách lẻ' : $customer->name,
                'stall_id' => $customer?->stall_id,
                'orders_count' => (int) $row->c,
                'revenue' => (int) $row->t - ($returns[(int) $row->customer_id] ?? 0),
                'paid' => (int) $row->p,
                // Số dư nợ hiện tại của khách không đưa ra đây: báo cáo này mở được mà không cần quyền Khách của vựa.
                'new_debt' => (int) $row->d,
            ];
        })->sortByDesc('revenue')->values()->all();
    }

    /**
     * Chi phí phát sinh của các ca theo loại (bốc xếp, cước xe, lương, khoản khác), nhiều tiền trước.
     *
     * @param  array<int, int>  $shiftIds
     * @return list<array{kind: string, label: string, amount: int, count: int}>
     */
    public function expensesByKind(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        return array_values(ShiftExpense::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('kind')
            ->selectRaw('kind, SUM(amount) as a, COUNT(*) as c')
            ->get()
            ->map(fn (\stdClass $row): array => [
                'kind' => (string) $row->kind,
                'label' => ShiftExpenseKind::tryFrom((string) $row->kind)?->label() ?? (string) $row->kind,
                'amount' => (int) $row->a,
                'count' => (int) $row->c,
            ])
            ->sortByDesc('amount')
            ->all());
    }

    /**
     * Tiền nợ thương lái thu trực tiếp trên CRM trong kỳ, đã trừ các lần đảo. Không thuộc ca nào nên không nằm
     * trong các số ở summarize(); kỳ tính theo ngày thu và ngày đảo.
     *
     * @return array{cash: int, transfer: int, total: int}
     */
    public function wholesalerCollected(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $stallId = null): array
    {
        $sum = ['cash' => 0, 'transfer' => 0];

        foreach (['created_at' => 1, 'reversed_at' => -1] as $column => $sign) {
            $rows = CrmAccess::scope(DebtCollection::query(), $user)->toBase()
                ->whereNull('shift_id')
                ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
                ->where($column, '>=', $from->startOfDay()->utc())
                ->where($column, '<', $to->addDay()->startOfDay()->utc())
                ->groupBy('payment_method')
                ->selectRaw('payment_method, SUM(amount) as a')
                ->pluck('a', 'payment_method');

            $sum['cash'] += $sign * (int) ($rows[PaymentMethod::Cash->value] ?? 0);
            $sum['transfer'] += $sign * (int) ($rows[PaymentMethod::Transfer->value] ?? 0);
        }

        return $sum + ['total' => $sum['cash'] + $sum['transfer']];
    }

    /**
     * Tiền khách trả lúc mua bằng chuyển khoản, theo ca.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, int>
     */
    private function salesTransfer(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        return Sale::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->where('payment_method', PaymentMethod::Transfer->value)
            ->groupBy('shift_id')
            ->selectRaw('shift_id, SUM('.Sale::TRANSFER_PAID_SQL.') as p')
            ->pluck('p', 'shift_id')
            ->map(fn ($p): int => (int) $p)
            ->all();
    }

    /**
     * Đổi số lượng phần nghìn sang số thường trước khi đưa ra trang, kèm hai số sau chi phí phát sinh:
     * tiền thực tế (tiền đã thu trừ phát sinh, đúng bằng tiền vựa nộp về thương lái) và lợi nhuận vựa sau phát sinh.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function out(array $row): array
    {
        $row['shrink_qty'] = Qty::num((int) $row['shrink_qty']);
        $row['net_collected'] = (int) $row['collected'] - (int) $row['expenses_total'];
        $row['net_profit'] = (int) $row['profit'] - (int) $row['expenses_total'];

        return $row;
    }
}
