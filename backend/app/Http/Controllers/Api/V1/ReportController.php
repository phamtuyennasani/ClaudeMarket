<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Stall;
use App\Services\LotStats;
use App\Services\MetricsService;
use App\Services\PeriodService;
use App\Services\ProductImage;
use App\Services\ReportBuilder;
use App\Support\CustomerFilter;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Báo cáo của vựa. Vựa chỉ thấy số liệu của mình.
 */
class ReportController extends ApiController
{
    public function __construct(
        private readonly PeriodService $periods,
        private readonly MetricsService $metrics,
        private readonly ReportBuilder $reports,
        private readonly LotStats $lotStats,
    ) {}

    /**
     * Báo cáo trong khoảng đang xem (xem PeriodService), lọc được theo sản phẩm (products[])
     * và theo khách (customers[]: retail, wholesale hoặc id khách sỉ). Không lọc thì số tổng là số của cả vựa.
     */
    public function summary(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $period = $this->periods->fromRequest($request, $stall);

        /** @var array{products?: array<int, int|string>|null, customers?: array<int, mixed>|null} $input */
        $input = $request->validate([
            'products' => ['nullable', 'array', 'max:200'],
            'products.*' => ['integer'],
            'customers' => ['nullable', 'array', 'max:200'],
        ], [], ['products' => 'sản phẩm', 'products.*' => 'sản phẩm', 'customers' => 'khách']);

        $products = $this->productFilter($stall, $input['products'] ?? []);
        $productIds = $products->isEmpty() ? null : $products->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $customers = CustomerFilter::parse($stall, $input['customers'] ?? [], 'customers');
        $filtered = $productIds !== null || $customers !== null;

        $shifts = $period->shifts;
        $ids = $period->shiftIds();
        $per = $this->metrics->perShift($ids);
        $report = $this->reports->build($ids, $productIds, $customers);

        $total = ['orders_count' => 0, 'revenue' => 0, 'collected' => 0, 'profit' => 0, 'new_debt' => 0, 'debt_collected' => 0, 'cash_collected' => 0, 'transfer_collected' => 0];
        $salesPaid = 0;

        // Tiền vựa đã chi: ca đã chốt lấy tổng chi ghi lúc chốt, ca đang mở lấy khoản chi đã lưu nháp.
        // Khoản chi là của cả ca, không chia theo sản phẩm hay khách nên không đổi theo lọc.
        $spent = 0;
        $spentDraft = 0;
        foreach ($shifts as $shift) {
            $amount = $shift->spentAmount();
            $spent += $amount;
            $spentDraft += $shift->isOpen() ? $amount : 0;
        }

        foreach ($per as $row) {
            foreach (array_keys($total) as $key) {
                $total[$key] += $row[$key];
            }
            $salesPaid += $row['sales_paid'];
        }

        // Lợi nhuận theo lô trong khoảng đang xem: mọi lô có bán hoặc có bỏ hàng hư, lợi nhuận cao nhất trước.
        // Lô chưa có giá cho lái vẫn hiện, lợi nhuận để null ("thiếu giá") và xếp cuối.
        // Không lọc thì các dòng này đúng bằng MetricsService::lotRows.
        /** @var array<int, array{base_qty: int, amount: int, spoiled_qty: int, profit: int|null}> $byLot */
        $byLot = [];
        foreach ($report['lot_rows'] as $row) {
            $byLot[$row['lot_id']] ??= ['base_qty' => 0, 'amount' => 0, 'spoiled_qty' => 0, 'profit' => 0];
            $byLot[$row['lot_id']]['spoiled_qty'] += $row['spoiled_qty'];
            $byLot[$row['lot_id']]['base_qty'] += $row['base_qty'];
            $byLot[$row['lot_id']]['amount'] += $row['amount'];
            $byLot[$row['lot_id']]['profit'] = $row['profit'] === null || $byLot[$row['lot_id']]['profit'] === null
                ? null
                : $byLot[$row['lot_id']]['profit'] + $row['profit'];
        }

        // Lô thiếu giá cho lái đếm theo lô, không theo ca: một lô bán qua hai ca chỉ tính một lần.
        $lotsMissingBao = count(array_filter($byLot, fn (array $row): bool => $row['profit'] === null));

        uasort($byLot, fn (array $a, array $b): int => [$b['profit'] !== null, $b['profit'], $b['amount']] <=> [$a['profit'] !== null, $a['profit'], $a['amount']]);

        $limit = max(1, (int) config('market.report_row_limit', 2000));
        $truncatedAt = count($byLot) > $limit ? $limit : null;
        $byLot = array_slice($byLot, 0, $limit, true);

        $lots = Lot::query()->whereIn('id', array_keys($byLot))->with(['product', 'supplier'])->get()->keyBy('id');
        $lifetime = $this->lotStats->forLots(array_keys($byLot));

        $profitByLot = [];
        foreach ($byLot as $lotId => $row) {
            /** @var Lot $lot */
            $lot = $lots->get($lotId);
            $profitByLot[] = [
                'lot_id' => $lot->id,
                'lot_code' => $lot->code,
                'product_name' => $lot->product->name,
                'supplier_name' => $lot->supplier?->name,
                'image_url' => ProductImage::urlFor($lot->product),
                'base_unit' => $lot->product->base_unit,
                'received_at' => MarketTime::iso($lot->received_at),
                'unit_name' => $lot->unit_name,
                // Bán trong khoảng đang xem, đã trừ hàng khách trả.
                'sold_base_qty' => Qty::num($row['base_qty']),
                'sold_units' => Qty::num(Qty::toUnits($row['base_qty'], $lot->unit_base_qty)),
                'sold_amount' => $row['amount'],
                // Hàng hư bỏ khi phân lại trong khoảng đang xem, tiền của nó đã trừ vào lợi nhuận.
                'spoiled_qty' => Qty::num($row['spoiled_qty']),
                'profit' => $row['profit'],
                'missing_bao_price' => $row['profit'] === null,
                // Còn lại và hao hụt là số của lô tính tới lúc xem, không riêng khoảng đang xem.
                'remaining_qty' => Qty::num($lot->remaining_qty),
                'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
                'shrink_qty' => Qty::num($lot->shrinkQty($lifetime[$lot->id]['sold_base_qty'])),
            ];
        }

        $f = $report['summary'];
        $summary = $filtered
            ? [
                'orders_count' => $f['orders_count'],
                'revenue' => $f['revenue'],
                'collected' => $f['collected'],
                // Tiền đã thu tách theo hình thức; có lọc sản phẩm thì để trống như collected.
                'cash_collected' => $f['cash_collected'],
                'transfer_collected' => $f['transfer_collected'],
                'profit' => $f['profit'],
                'new_debt' => $f['new_debt'],
                'debt_collected' => $f['debt_collected'],
                'collected_ratio' => $f['collected'] !== null && $f['revenue'] > 0 ? round($f['collected'] / $f['revenue'], 4) : null,
                'profit_margin' => $f['revenue'] > 0 ? round($f['profit'] / $f['revenue'], 4) : null,
                'lots_missing_bao_price' => $lotsMissingBao,
                'paid_at_sale' => $f['paid_at_sale'],
                'revenue_share' => $total['revenue'] > 0 ? round($f['revenue'] / $total['revenue'], 4) : null,
                'sold' => $f['sold'],
                'spent' => $spent,
                'spent_draft' => $spentDraft,
            ]
            : [
                ...$total,
                'collected_ratio' => $total['revenue'] > 0 ? round($total['collected'] / $total['revenue'], 4) : null,
                'profit_margin' => $total['revenue'] > 0 ? round($total['profit'] / $total['revenue'], 4) : null,
                'lots_missing_bao_price' => $lotsMissingBao,
                'paid_at_sale' => $salesPaid,
                'revenue_share' => null,
                'sold' => null,
                'spent' => $spent,
                'spent_draft' => $spentDraft,
            ];

        return response()->json([
            'range' => $period->range,
            'from' => $period->from,
            'to' => $period->to,
            'shifts_count' => $shifts->count(),
            'period' => $period->toArray(),
            'filtered' => $filtered,
            'filters' => [
                'products' => $products->map(fn (Product $p): array => ['id' => $p->id, 'name' => $p->name])->values()->all(),
                'customers' => $customers?->labels() ?? [],
            ],
            'summary' => $summary,
            'revenue_by_shift' => $shifts->map(fn (Shift $s): array => [
                ...Present::shift($s),
                'revenue' => $filtered ? ($report['by_shift'][$s->id]['revenue'] ?? 0) : $per[$s->id]['revenue'],
                'profit' => $filtered ? ($report['by_shift'][$s->id]['profit'] ?? 0) : $per[$s->id]['profit'],
                // Tiền vựa đã chi trong ca (ca đang mở: khoản chi đã lưu nháp), không theo lọc.
                'spent' => $s->spentAmount(),
            ])->values()->all(),
            'profit_by_lot' => $profitByLot,
            // Khác null khi số lô vượt giới hạn tải của báo cáo: danh sách chưa đủ.
            'profit_by_lot_truncated_at' => $truncatedAt,
            'by_product' => $report['by_product'],
            'by_customer' => $report['by_customer'],
            'by_customer_total' => $report['by_customer_total'],
            'product_options' => $report['product_options'],
        ]);
    }

    /**
     * Sản phẩm được chọn để lọc, theo thứ tự gửi lên. Sản phẩm chưa từng có lô ở vựa thì bỏ qua.
     *
     * @param  array<int, int|string>  $ids
     * @return Collection<int, Product>
     */
    private function productFilter(Stall $stall, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return new Collection;
        }

        $found = Product::query()
            ->whereIn('id', $ids)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('lots')
                ->whereColumn('lots.product_id', 'products.id')
                ->where('lots.stall_id', $stall->id))
            ->get()
            ->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id): ?Product => $found->get($id), $ids))));
    }
}
