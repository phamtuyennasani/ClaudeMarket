<?php

namespace App\Services;

use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

/**
 * Số liệu theo ca: số đơn, doanh thu, tiền đã thu và lợi nhuận của vựa.
 *
 * Doanh thu gồm cả phần ghi nợ, đã trừ hàng trả ghi trong ca.
 * Tiền đã thu = tiền bán + thu nợ − đảo thu nợ − tiền trả lại khi khách trả hàng.
 * Lợi nhuận = doanh thu − giá cho lái của phần hàng đã bán và phần hư bỏ khi phân lại hàng, chỉ tính lô đã có
 * giá cho lái. Hao hụt ghi lúc chốt ca không trừ vào lợi nhuận.
 */
class MetricsService
{
    /**
     * @return array{orders_count: int, revenue: int, sales_paid: int, new_debt: int, debt_orders_count: int, debt_customers_count: int, debt_collected: int, cash_refunded: int, collected: int, cash_collected: int, transfer_collected: int, profit: int, lots_missing_bao_price: int}
     */
    public function forShift(Shift $shift): array
    {
        return $this->perShift([$shift->id])[$shift->id];
    }

    /**
     * Tiền đã thu tách theo hình thức: chuyển khoản là tiền đơn trả bằng chuyển khoản cộng lần thu nợ
     * bằng chuyển khoản; tiền mặt là phần còn lại (tiền trả lại khách luôn là tiền mặt).
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{orders_count: int, revenue: int, sales_paid: int, new_debt: int, debt_orders_count: int, debt_customers_count: int, debt_collected: int, cash_refunded: int, collected: int, cash_collected: int, transfer_collected: int, profit: int, lots_missing_bao_price: int}>
     */
    public function perShift(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $sales = Sale::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('shift_id')
            ->selectRaw('shift_id, COUNT(*) as c, SUM(total_amount) as t, SUM(paid_amount) as p, SUM(debt_amount) as d')
            ->selectRaw('SUM(CASE WHEN debt_amount > 0 THEN 1 ELSE 0 END) as dc')
            ->selectRaw('COUNT(DISTINCT CASE WHEN debt_amount > 0 THEN customer_id END) as dcust')
            ->selectRaw('SUM('.Sale::TRANSFER_PAID_SQL.') as pt')
            ->get()
            ->keyBy('shift_id');

        $returns = SaleReturn::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('shift_id')
            ->selectRaw('shift_id, SUM(total_amount) as t, SUM(cash_refund_amount) as f')
            ->get()
            ->keyBy('shift_id');

        $collected = DebtCollection::query()->toBase()
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('shift_id')
            ->selectRaw("shift_id, SUM(amount) as a, SUM(CASE WHEN payment_method = 'transfer' THEN amount ELSE 0 END) as t")
            ->get()
            ->keyBy('shift_id');

        // Đảo thu nợ trừ vào ca đảo, theo hình thức của lần thu bị đảo.
        $reversed = DebtCollection::query()->toBase()
            ->whereIn('reversal_shift_id', $shiftIds)
            ->groupBy('reversal_shift_id')
            ->selectRaw("reversal_shift_id, SUM(amount) as a, SUM(CASE WHEN payment_method = 'transfer' THEN amount ELSE 0 END) as t")
            ->get()
            ->keyBy('reversal_shift_id');

        /** @var array<int, int> $profit */
        $profit = [];
        /** @var array<int, int> $missing */
        $missing = [];

        foreach ($this->lotRows($shiftIds) as $row) {
            if ($row['profit'] === null) {
                $missing[$row['shift_id']] = ($missing[$row['shift_id']] ?? 0) + 1;
            } else {
                $profit[$row['shift_id']] = ($profit[$row['shift_id']] ?? 0) + $row['profit'];
            }
        }

        $out = [];

        foreach ($shiftIds as $id) {
            $sale = $sales->get($id);
            $return = $returns->get($id);
            $salesPaid = (int) ($sale->p ?? 0);
            $in = $collected->get($id);
            $undone = $reversed->get($id);
            $debtCollected = (int) ($in->a ?? 0) - (int) ($undone->a ?? 0);
            $cashRefunded = (int) ($return->f ?? 0);
            $total = $salesPaid + $debtCollected - $cashRefunded;
            $transfer = (int) ($sale->pt ?? 0) + (int) ($in->t ?? 0) - (int) ($undone->t ?? 0);

            $out[$id] = [
                'orders_count' => (int) ($sale->c ?? 0),
                'revenue' => (int) ($sale->t ?? 0) - (int) ($return->t ?? 0),
                'sales_paid' => $salesPaid,
                'new_debt' => (int) ($sale->d ?? 0),
                'debt_orders_count' => (int) ($sale->dc ?? 0),
                'debt_customers_count' => (int) ($sale->dcust ?? 0),
                'debt_collected' => $debtCollected,
                'cash_refunded' => $cashRefunded,
                'collected' => $total,
                'cash_collected' => $total - $transfer,
                'transfer_collected' => $transfer,
                'profit' => $profit[$id] ?? 0,
                'lots_missing_bao_price' => $missing[$id] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * Lượng bán ròng và phần hư bỏ khi phân lại hàng, theo từng ca và từng lô, kèm lợi nhuận nếu lô đã có giá cho lái.
     * Lô chỉ bỏ hàng hư mà không bán trong ca cũng có một dòng, doanh thu 0 và lợi nhuận âm.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{shift_id: int, lot_id: int, amount: int, base_qty: int, spoiled_qty: int, profit: int|null}>
     */
    public function lotRows(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        /** @var array<string, array{shift_id: int, lot_id: int, amount: int, base_qty: int, spoiled_qty: int}> $acc */
        $acc = [];

        $sold = DB::table('sale_lines')
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereIn('sales.shift_id', $shiftIds)
            ->groupBy('sales.shift_id', 'sale_lines.lot_id')
            ->selectRaw('sales.shift_id as shift_id, sale_lines.lot_id as lot_id, SUM(sale_lines.amount) as a, SUM(sale_lines.base_qty) as q')
            ->get();

        foreach ($sold as $row) {
            $acc[$row->shift_id.':'.$row->lot_id] = [
                'shift_id' => (int) $row->shift_id,
                'lot_id' => (int) $row->lot_id,
                'amount' => (int) $row->a,
                'base_qty' => Qty::milli($row->q),
                'spoiled_qty' => 0,
            ];
        }

        $returned = DB::table('sale_return_lines')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_lines.sale_return_id')
            ->whereIn('sale_returns.shift_id', $shiftIds)
            ->groupBy('sale_returns.shift_id', 'sale_return_lines.lot_id')
            ->selectRaw('sale_returns.shift_id as shift_id, sale_return_lines.lot_id as lot_id, SUM(sale_return_lines.amount) as a, SUM(sale_return_lines.base_qty) as q')
            ->get();

        foreach ($returned as $row) {
            $key = $row->shift_id.':'.$row->lot_id;
            $acc[$key] ??= ['shift_id' => (int) $row->shift_id, 'lot_id' => (int) $row->lot_id, 'amount' => 0, 'base_qty' => 0, 'spoiled_qty' => 0];
            $acc[$key]['amount'] -= (int) $row->a;
            $acc[$key]['base_qty'] -= Qty::milli($row->q);
        }

        foreach (self::spoiled($shiftIds) as $row) {
            $key = $row['shift_id'].':'.$row['lot_id'];
            $acc[$key] ??= ['shift_id' => $row['shift_id'], 'lot_id' => $row['lot_id'], 'amount' => 0, 'base_qty' => 0, 'spoiled_qty' => 0];
            $acc[$key]['spoiled_qty'] = $row['spoiled_qty'];
        }

        $lots = Lot::query()->whereIn('id', array_unique(array_column($acc, 'lot_id')))->get()->keyBy('id');

        $rows = [];
        foreach ($acc as $row) {
            $cost = $lots->get($row['lot_id'])?->baoCostOf($row['base_qty'] + $row['spoiled_qty']);
            $rows[] = [...$row, 'profit' => $cost === null ? null : $row['amount'] - $cost];
        }

        return $rows;
    }

    /**
     * Phần hư bỏ khi phân lại hàng, gom theo ca và lô.
     *
     * @param  array<int, int>  $shiftIds
     * @return list<array{shift_id: int, lot_id: int, product_id: int, spoiled_qty: int}>
     */
    public static function spoiled(array $shiftIds): array
    {
        return array_values(DB::table('lot_repacks')
            ->join('lots', 'lots.id', '=', 'lot_repacks.lot_id')
            ->whereIn('lot_repacks.shift_id', $shiftIds)
            ->where('lot_repacks.spoiled_qty', '>', 0)
            ->groupBy('lot_repacks.shift_id', 'lot_repacks.lot_id', 'lots.product_id')
            ->selectRaw('lot_repacks.shift_id as shift_id, lot_repacks.lot_id as lot_id, lots.product_id as product_id, SUM(lot_repacks.spoiled_qty) as q')
            ->get()
            ->map(fn (\stdClass $row): array => [
                'shift_id' => (int) $row->shift_id,
                'lot_id' => (int) $row->lot_id,
                'product_id' => (int) $row->product_id,
                'spoiled_qty' => Qty::milli($row->q),
            ])
            ->all());
    }
}
