<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Sale;
use App\Support\CustomerFilter;
use App\Support\Qty;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo của vựa có lọc theo sản phẩm và khách: tổng, theo ca, theo lô, theo sản phẩm, theo khách.
 *
 * Đọc dòng bán và dòng trả một lần, gom theo (ca, lô, sản phẩm, khách), rồi cộng ra các bảng trong PHP.
 * Cách tính giống MetricsService: doanh thu đã trừ hàng trả ghi trong khoảng (trả hàng tính theo ca ghi trả,
 * lọc theo khách và sản phẩm của đơn gốc), lợi nhuận theo (ca, lô) bằng giá cho lái, lô chưa có giá cho lái
 * thì phần đó không có lợi nhuận.
 */
class ReportBuilder
{
    /** Khóa của khách lẻ trong các mảng theo khách (id khách luôn từ 1). */
    private const RETAIL = 0;

    /**
     * @param  array<int, int>  $shiftIds
     * @param  array<int, int>|null  $productIds  null là không lọc sản phẩm
     * @return array{
     *     summary: array{orders_count: int, revenue: int, profit: int, paid_at_sale: int, new_debt: int, debt_collected: int, collected: int|null, cash_collected: int|null, transfer_collected: int|null, sold: array{units: array<int, array{unit: string, qty: int|float}>, base: array<int, array{unit: string, qty: int|float}>}|null},
     *     by_shift: array<int, array{revenue: int, profit: int}>,
     *     lot_rows: array<int, array{shift_id: int, lot_id: int, amount: int, base_qty: int, spoiled_qty: int, profit: int|null}>,
     *     by_product: array<int, array<string, mixed>>,
     *     by_customer: array<int, array<string, mixed>>,
     *     by_customer_total: array{orders_count: int, revenue: int, paid_at_sale: int, new_debt: int, debt_collected: int, collected: int, cash_collected: int, transfer_collected: int},
     *     product_options: array<int, array<string, mixed>>,
     * }
     */
    public function build(array $shiftIds, ?array $productIds, ?CustomerFilter $customers): array
    {
        $rows = $this->rows($shiftIds);
        $orders = $this->orders($shiftIds);
        $productOrders = $productIds === null ? [] : $this->ordersWithProducts($shiftIds, $productIds);
        $collected = $this->collections($shiftIds);
        $refunds = $this->refunds($shiftIds);
        // Hàng hư bỏ khi phân lại không thuộc khách nào: lọc theo khách thì không tính.
        $spoiled = $customers === null ? MetricsService::spoiled($shiftIds) : [];

        $lots = Lot::query()->whereIn('id', array_unique([...array_column($rows, 'lot_id'), ...array_column($spoiled, 'lot_id')]))->with('supplier')->get()->keyBy('id');
        $products = Product::query()->whereIn('id', array_unique([...array_column($rows, 'product_id'), ...array_column($spoiled, 'product_id')]))->get()->keyBy('id');

        $productSet = $productIds === null ? null : array_flip($productIds);
        $matchesCustomer = fn (int $key): bool => $customers === null || $customers->matches($key === self::RETAIL ? null : $key);
        $filtered = array_values(array_filter(
            $rows,
            fn (array $r): bool => ($productSet === null || isset($productSet[$r['product_id']])) && $matchesCustomer($r['customer']),
        ));

        $spoiled = array_values(array_filter($spoiled, fn (array $r): bool => $productSet === null || isset($productSet[$r['product_id']])));

        $lotRows = $this->lotRows($filtered, $lots, $spoiled);

        $byShift = [];
        foreach ($lotRows as $row) {
            $byShift[$row['shift_id']] ??= ['revenue' => 0, 'profit' => 0];
            $byShift[$row['shift_id']]['revenue'] += $row['amount'];
            $byShift[$row['shift_id']]['profit'] += $row['profit'] ?? 0;
        }

        // Khách có đơn, có thu nợ hoặc đảo thu nợ, hoặc có hàng trả trong khoảng (sau lọc khách).
        $customerKeys = array_unique([
            ...array_keys($orders),
            ...array_keys($collected),
            ...array_column($filtered, 'customer'),
        ]);
        $customerKeys = array_values(array_filter($customerKeys, $matchesCustomer));

        $byCustomer = $this->byCustomer($customerKeys, $filtered, $orders, $productOrders, $collected, $refunds, $productIds !== null, $lots);

        $total = ['orders_count' => 0, 'revenue' => 0, 'paid_at_sale' => 0, 'new_debt' => 0, 'debt_collected' => 0, 'collected' => 0, 'cash_collected' => 0, 'transfer_collected' => 0];
        foreach ($byCustomer as $row) {
            foreach (array_keys($total) as $key) {
                $total[$key] += $row[$key];
            }
        }

        $refunded = 0;
        foreach ($refunds as $key => $amount) {
            $refunded += $matchesCustomer($key) ? $amount : 0;
        }

        $summaryCollected = $total['paid_at_sale'] + $total['debt_collected'] - $refunded;
        $byProduct = $productIds !== null;

        return [
            'summary' => [
                'orders_count' => $total['orders_count'],
                'revenue' => $total['revenue'],
                'paid_at_sale' => $total['paid_at_sale'],
                'new_debt' => $total['new_debt'],
                'debt_collected' => $total['debt_collected'],
                'profit' => array_sum(array_map(fn (array $r): int => $r['profit'] ?? 0, $lotRows)),
                // Tiền thu không chia được theo sản phẩm: có lọc sản phẩm thì để trống.
                'collected' => $byProduct ? null : $summaryCollected,
                // Tiền đã thu tách theo hình thức; tiền trả lại khách luôn là tiền mặt.
                'cash_collected' => $byProduct ? null : $summaryCollected - $total['transfer_collected'],
                'transfer_collected' => $byProduct ? null : $total['transfer_collected'],
                'sold' => $productIds === null ? null : $this->sold($filtered, $lots, $products),
            ],
            'by_shift' => $byShift,
            'lot_rows' => $lotRows,
            'by_product' => $this->byProduct($filtered, $lots, $products, withShare: true, spoiled: $spoiled),
            'by_customer' => $byCustomer,
            'by_customer_total' => $total,
            'product_options' => array_map(fn (array $p): array => [
                'id' => $p['product_id'],
                'name' => $p['name'],
                'supplier_names' => $p['supplier_names'],
                'base_unit' => $p['base_unit'],
                'sold_units' => $p['sold_units'],
                'sold_base_qty' => $p['sold_base_qty'],
                'revenue' => $p['revenue'],
            ], $this->byProduct($rows, $lots, $products, withShare: false)),
        ];
    }

    /**
     * Dòng bán trừ dòng trả, gom theo (ca, lô, sản phẩm, khách). Dòng trả lấy sản phẩm của dòng đơn gốc
     * và khách của đơn gốc.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>
     */
    private function rows(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $sold = DB::table('sale_lines')
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereIn('sales.shift_id', $shiftIds)
            ->groupBy('sales.shift_id', 'sale_lines.lot_id', 'sale_lines.product_id', 'sales.customer_id')
            ->selectRaw('sales.shift_id as shift_id, sale_lines.lot_id as lot_id, sale_lines.product_id as product_id, sales.customer_id as customer_id')
            ->selectRaw('SUM(sale_lines.amount) as a, SUM(sale_lines.base_qty) as q')
            ->get();

        $returned = DB::table('sale_return_lines')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_lines.sale_return_id')
            ->join('sale_lines', 'sale_lines.id', '=', 'sale_return_lines.sale_line_id')
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->whereIn('sale_returns.shift_id', $shiftIds)
            ->groupBy('sale_returns.shift_id', 'sale_return_lines.lot_id', 'sale_lines.product_id', 'sales.customer_id')
            ->selectRaw('sale_returns.shift_id as shift_id, sale_return_lines.lot_id as lot_id, sale_lines.product_id as product_id, sales.customer_id as customer_id')
            ->selectRaw('SUM(sale_return_lines.amount) as a, SUM(sale_return_lines.base_qty) as q')
            ->get();

        /** @var array<string, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}> $acc */
        $acc = [];

        foreach ([[$sold, 1], [$returned, -1]] as [$result, $sign]) {
            foreach ($result as $row) {
                $customer = $row->customer_id === null ? self::RETAIL : (int) $row->customer_id;
                $key = $row->shift_id.':'.$row->lot_id.':'.$row->product_id.':'.$customer;
                $acc[$key] ??= [
                    'shift_id' => (int) $row->shift_id,
                    'lot_id' => (int) $row->lot_id,
                    'product_id' => (int) $row->product_id,
                    'customer' => $customer,
                    'amount' => 0,
                    'base_qty' => 0,
                ];
                $acc[$key]['amount'] += $sign * (int) $row->a;
                $acc[$key]['base_qty'] += $sign * Qty::milli($row->q);
            }
        }

        return array_values($acc);
    }

    /**
     * Số đơn, tiền khách trả lúc mua (kèm phần trả bằng chuyển khoản) và ghi nợ mới theo khách.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{count: int, paid: int, paid_transfer: int, debt: int}>
     */
    private function orders(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('sales')
            ->whereIn('shift_id', $shiftIds)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as c, SUM(paid_amount) as p, SUM(debt_amount) as d')
            ->selectRaw('SUM('.Sale::TRANSFER_PAID_SQL.') as pt')
            ->get();

        foreach ($rows as $row) {
            $out[$row->customer_id === null ? self::RETAIL : (int) $row->customer_id] = [
                'count' => (int) $row->c,
                'paid' => (int) $row->p,
                'paid_transfer' => (int) $row->pt,
                'debt' => (int) $row->d,
            ];
        }

        return $out;
    }

    /**
     * Số đơn có ít nhất một dòng của các sản phẩm được chọn, theo khách.
     *
     * @param  array<int, int>  $shiftIds
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    private function ordersWithProducts(array $shiftIds, array $productIds): array
    {
        if ($shiftIds === [] || $productIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('sales')
            ->whereIn('shift_id', $shiftIds)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('sale_lines')
                ->whereColumn('sale_lines.sale_id', 'sales.id')
                ->whereIn('sale_lines.product_id', $productIds))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as c')
            ->get();

        foreach ($rows as $row) {
            $out[$row->customer_id === null ? self::RETAIL : (int) $row->customer_id] = (int) $row->c;
        }

        return $out;
    }

    /**
     * Thu nợ trừ đảo thu nợ trong khoảng, theo khách (kể cả nợ của đơn cũ hơn khoảng), kèm phần thu bằng
     * chuyển khoản. Đảo thu nợ trừ theo hình thức của lần thu bị đảo.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, array{amount: int, transfer: int}>
     */
    private function collections(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $out = [];

        foreach (['shift_id' => 1, 'reversal_shift_id' => -1] as $column => $sign) {
            $rows = DB::table('debt_collections')
                ->whereIn($column, $shiftIds)
                ->groupBy('customer_id')
                ->selectRaw("customer_id, SUM(amount) as a, SUM(CASE WHEN payment_method = 'transfer' THEN amount ELSE 0 END) as t")
                ->get();

            foreach ($rows as $row) {
                $key = (int) $row->customer_id;
                $out[$key] ??= ['amount' => 0, 'transfer' => 0];
                $out[$key]['amount'] += $sign * (int) $row->a;
                $out[$key]['transfer'] += $sign * (int) $row->t;
            }
        }

        return $out;
    }

    /**
     * Tiền trả lại khi khách trả hàng trong khoảng, theo khách của đơn gốc.
     *
     * @param  array<int, int>  $shiftIds
     * @return array<int, int>
     */
    private function refunds(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('sale_returns')
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->whereIn('sale_returns.shift_id', $shiftIds)
            ->groupBy('sales.customer_id')
            ->selectRaw('sales.customer_id as customer_id, SUM(sale_returns.cash_refund_amount) as f')
            ->get();

        foreach ($rows as $row) {
            $out[$row->customer_id === null ? self::RETAIL : (int) $row->customer_id] = (int) $row->f;
        }

        return $out;
    }

    /**
     * Gom theo (ca, lô) và tính lợi nhuận như MetricsService::lotRows.
     *
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>  $rows
     * @param  Collection<int, Lot>  $lots
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, spoiled_qty: int}>  $spoiled
     * @return array<int, array{shift_id: int, lot_id: int, amount: int, base_qty: int, spoiled_qty: int, profit: int|null}>
     */
    private function lotRows(array $rows, Collection $lots, array $spoiled = []): array
    {
        /** @var array<string, array{shift_id: int, lot_id: int, amount: int, base_qty: int, spoiled_qty: int}> $acc */
        $acc = [];

        foreach ($rows as $row) {
            $key = $row['shift_id'].':'.$row['lot_id'];
            $acc[$key] ??= ['shift_id' => $row['shift_id'], 'lot_id' => $row['lot_id'], 'amount' => 0, 'base_qty' => 0, 'spoiled_qty' => 0];
            $acc[$key]['amount'] += $row['amount'];
            $acc[$key]['base_qty'] += $row['base_qty'];
        }

        foreach ($spoiled as $row) {
            $key = $row['shift_id'].':'.$row['lot_id'];
            $acc[$key] ??= ['shift_id' => $row['shift_id'], 'lot_id' => $row['lot_id'], 'amount' => 0, 'base_qty' => 0, 'spoiled_qty' => 0];
            $acc[$key]['spoiled_qty'] += $row['spoiled_qty'];
        }

        $out = [];
        foreach ($acc as $row) {
            $cost = $lots->get($row['lot_id'])?->baoCostOf($row['base_qty'] + $row['spoiled_qty']);
            $out[] = [...$row, 'profit' => $cost === null ? null : $row['amount'] - $cost];
        }

        return $out;
    }

    /**
     * Theo sản phẩm, doanh thu cao nhất trước.
     *
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>  $rows
     * @param  Collection<int, Lot>  $lots
     * @param  Collection<int, Product>  $products
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, spoiled_qty: int}>  $spoiled
     * @return array<int, array<string, mixed>>
     */
    private function byProduct(array $rows, Collection $lots, Collection $products, bool $withShare, array $spoiled = []): array
    {
        /** @var array<int, array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['product_id']][] = $row;
        }
        $spoiledBy = [];
        foreach ($spoiled as $row) {
            $spoiledBy[$row['product_id']][] = $row;
            $grouped[$row['product_id']] ??= [];
        }

        $out = [];
        foreach ($grouped as $productId => $items) {
            $product = $products->get($productId);
            $revenue = array_sum(array_column($items, 'amount'));
            $profit = null;
            $missing = [];
            $suppliers = [];

            foreach ($items as $row) {
                $supplier = $lots->get($row['lot_id'])?->supplier?->name;
                if ($supplier !== null) {
                    $suppliers[$supplier] = ($suppliers[$supplier] ?? 0) + $row['amount'];
                }
            }
            arsort($suppliers);

            foreach ($this->lotRows($items, $lots, $spoiledBy[$productId] ?? []) as $row) {
                if ($row['profit'] === null) {
                    $missing[$row['lot_id']] = true;
                } else {
                    $profit = ($profit ?? 0) + $row['profit'];
                }
            }

            $out[] = [
                'product_id' => $productId,
                'name' => $product === null ? '' : $product->name,
                // Nhà cung cấp của các lô đã bán, bán nhiều tiền nhất trước.
                'supplier_names' => array_map(strval(...), array_keys($suppliers)),
                'image_url' => $product === null ? null : ProductImage::urlFor($product),
                'base_unit' => $product === null ? '' : $product->base_unit,
                'sold_units' => $this->units($items, $lots),
                'sold_base_qty' => Qty::num(array_sum(array_column($items, 'base_qty'))),
                'revenue' => $revenue,
                'revenue_share' => null,
                // Chỉ cộng phần đã có giá cho lái; mọi lô của sản phẩm đều thiếu giá cho lái thì để trống.
                'profit' => $profit,
                'margin' => $profit !== null && $revenue > 0 ? round($profit / $revenue, 4) : null,
                'lots_missing_bao_price' => count($missing),
            ];
        }

        usort($out, fn (array $a, array $b): int => [$b['revenue'], $a['name']] <=> [$a['revenue'], $b['name']]);

        if (! $withShare) {
            return $out;
        }

        $total = array_sum(array_column($out, 'revenue'));

        return array_map(fn (array $p): array => [
            ...$p,
            'revenue_share' => $total > 0 ? round($p['revenue'] / $total, 4) : null,
        ], $out);
    }

    /**
     * Theo khách: khách lẻ gộp một dòng đứng đầu, rồi khách sỉ doanh thu cao nhất trước.
     *
     * @param  array<int, int>  $keys
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>  $rows
     * @param  array<int, array{count: int, paid: int, debt: int}>  $orders
     * @param  array<int, int>  $productOrders
     * @param  array<int, array{amount: int, transfer: int}>  $collected
     * @param  array<int, int>  $refunds
     * @param  Collection<int, Lot>  $lots
     * @return array<int, array{key: string, customer_id: int|null, name: string, kind: string, phone: string|null, orders_count: int, revenue: int, paid_at_sale: int, new_debt: int, debt_collected: int, collected: int, cash_collected: int, transfer_collected: int, sold_units: array<int, array{unit: string, qty: int|float}>|null}>
     */
    private function byCustomer(array $keys, array $rows, array $orders, array $productOrders, array $collected, array $refunds, bool $byProduct, Collection $lots): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['customer']][] = $row;
        }

        $models = Customer::query()->whereIn('id', array_filter($keys))->get()->keyBy('id');

        $out = [];
        foreach ($keys as $key) {
            $retail = $key === self::RETAIL;
            $customer = $retail ? null : $models->get($key);
            $items = $grouped[$key] ?? [];
            $paid = $orders[$key]['paid'] ?? 0;
            $debtCollected = $collected[$key]['amount'] ?? 0;
            // Tiền đã thu của khách: trả lúc mua cộng thu nợ, trừ tiền trả lại khi khách trả hàng (luôn là tiền mặt).
            $money = $paid + $debtCollected - ($refunds[$key] ?? 0);
            $transfer = ($orders[$key]['paid_transfer'] ?? 0) + ($collected[$key]['transfer'] ?? 0);

            $out[] = [
                'key' => $retail ? 'retail' : (string) $key,
                'customer_id' => $retail ? null : $key,
                'name' => $retail ? 'Khách lẻ' : ($customer === null ? '' : $customer->name),
                'kind' => $retail ? 'retail' : 'wholesale',
                'phone' => $customer?->phone,
                'orders_count' => $byProduct ? ($productOrders[$key] ?? 0) : ($orders[$key]['count'] ?? 0),
                'revenue' => array_sum(array_column($items, 'amount')),
                'paid_at_sale' => $paid,
                'new_debt' => $orders[$key]['debt'] ?? 0,
                'debt_collected' => $debtCollected,
                'collected' => $money,
                'cash_collected' => $money - $transfer,
                'transfer_collected' => $transfer,
                'sold_units' => $byProduct ? $this->units($items, $lots) : null,
            ];
        }

        usort($out, fn (array $a, array $b): int => [$a['kind'] !== 'retail', $b['revenue'], $a['name']] <=> [$b['kind'] !== 'retail', $a['revenue'], $b['name']]);

        return $out;
    }

    /**
     * Lượng bán của các sản phẩm được chọn: theo đơn vị của lô và theo đơn vị gốc.
     *
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>  $rows
     * @param  Collection<int, Lot>  $lots
     * @param  Collection<int, Product>  $products
     * @return array{units: array<int, array{unit: string, qty: int|float}>, base: array<int, array{unit: string, qty: int|float}>}
     */
    private function sold(array $rows, Collection $lots, Collection $products): array
    {
        $base = [];
        foreach ($rows as $row) {
            $unit = $products->get($row['product_id'])->base_unit ?? '';
            $base[$unit] = ($base[$unit] ?? 0) + $row['base_qty'];
        }

        return ['units' => $this->units($rows, $lots), 'base' => self::unitList($base)];
    }

    /**
     * Cộng số quy cách theo tên đơn vị của lô: đổi lượng bán của từng lô ra số quy cách của lô đó rồi cộng.
     *
     * @param  array<int, array{shift_id: int, lot_id: int, product_id: int, customer: int, amount: int, base_qty: int}>  $rows
     * @param  Collection<int, Lot>  $lots
     * @return array<int, array{unit: string, qty: int|float}>
     */
    private function units(array $rows, Collection $lots): array
    {
        $perLot = [];
        foreach ($rows as $row) {
            $perLot[$row['lot_id']] = ($perLot[$row['lot_id']] ?? 0) + $row['base_qty'];
        }

        $units = [];
        foreach ($perLot as $lotId => $baseQty) {
            $lot = $lots->get($lotId);

            if ($lot !== null) {
                $units[$lot->unit_name] = ($units[$lot->unit_name] ?? 0) + Qty::toUnits($baseQty, $lot->unit_base_qty);
            }
        }

        return self::unitList($units);
    }

    /**
     * @param  array<string, int>  $qtyByUnit  số phần nghìn theo tên đơn vị
     * @return array<int, array{unit: string, qty: int|float}>
     */
    private static function unitList(array $qtyByUnit): array
    {
        $qtyByUnit = array_filter($qtyByUnit, fn (int $qty): bool => $qty !== 0);
        uksort($qtyByUnit, fn (string $a, string $b): int => [$qtyByUnit[$b], $a] <=> [$qtyByUnit[$a], $b]);

        $out = [];
        foreach ($qtyByUnit as $unit => $qty) {
            $out[] = ['unit' => (string) $unit, 'qty' => Qty::num($qty) ?? 0];
        }

        return $out;
    }
}
