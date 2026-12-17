<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\User;
use App\Support\Qty;
use App\Support\VietText;
use Carbon\CarbonImmutable;

/** Mỗi nguồn được lọc theo quyền trước khi tổng hợp. Ghép bằng khóa nội bộ, không ghép theo tên. */
final class AssistantDataset
{
    public function __construct(private readonly StallReportService $reports) {}

    /** @return array{array<int|string,array<string,mixed>>,int} */
    public function sales(User $user, AnalysisPlan $plan, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $q = $plan->query;
        $shifts = $this->reports->shifts($user, $from, $to, $q->stallId, $q->slot);
        if ($shifts->count() > 5000) {
            SalesReportQuestion::ask('Có hơn 5.000 ca. Bạn chọn kỳ ngắn hơn hoặc một vựa cụ thể nhé.');
        }
        $rows = [];
        if ($q->group === 'product') {
            $named = self::productIds($q);
            foreach ($this->reports->byProductWithOrders($shifts->modelKeys()) as $item) {
                if (! self::matchesProduct($q, $named, $item['product_id'], $item['base_unit'])) {
                    continue;
                }
                $rows[$item['product_id']] = [
                    'label' => $item['product_name'], 'unit' => $item['base_unit'],
                    'base_qty' => $item['base_qty'], 'orders_count' => $item['orders_count'],
                    'revenue' => $item['revenue'], 'profit' => $item['missing_bao_price'] ? null : $item['profit'],
                ];
            }
        } elseif ($q->group === 'customer') {
            $stalls = array_column(CrmAccess::stalls($user), 'code', 'id');
            $named = $q->customer === null ? null : AssistantNames::customers($user, $q->stallId, $q->customer)['ids'];
            foreach ($this->reports->byCustomer($shifts->modelKeys()) as $item) {
                if ($named !== null && ! in_array((int) ($item['customer_id'] ?? 0), $named, true)) {
                    continue;
                }
                $code = $stalls[$item['stall_id']] ?? null;
                $rows[$item['customer_id'] ?? 0] = [
                    'label' => $item['customer_name'].($code ? ' · '.$code : ''),
                    'orders_count' => $item['orders_count'], 'revenue' => $item['revenue'], 'new_debt' => $item['new_debt'],
                ];
            }
        } else {
            $sales = $this->reports->summarize($shifts, $from, $to);
            $items = match ($q->group) {
                'stall' => $sales['by_stall'],
                'slot' => $sales['by_slot'],
                'day' => $sales['by_day'],
                'summary' => [$sales['totals']],
                default => ReportTools::invalid(),
            };
            foreach ($items as $i => $item) {
                [$key, $label] = match ($q->group) {
                    'stall' => [$item['stall_id'], $item['stall_name'].' · '.$item['stall_code']],
                    'slot' => [$item['slot'], $item['label']],
                    'day' => [$i, $from->addDays($i)->format('d/m/Y')],
                    default => [0, 'Tổng cộng'],
                };
                if ($item['lots_missing_bao_price'] > 0) {
                    $item['profit'] = $item['net_profit'] = null;
                }
                $rows[$key] = ['label' => $label] + $item;
            }
        }

        return [$rows, $shifts->filter(fn (Shift $shift) => $shift->isOpen())->count()];
    }

    /** @return array<int,array{label:string,unit:string,stock_qty:int|float}> */
    public function stock(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'stock'), 403);
        $named = self::productIds($q);
        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($named !== null, fn ($b) => $b->whereIn('product_id', $named))
            ->selectRaw('product_id, SUM(remaining_qty) AS remaining')
            ->groupBy('product_id')->with('product:id,name,base_unit')->get();
        $rows = [];
        foreach ($lots as $lot) {
            $product = $lot->product;
            if ($product && self::matchesProduct($q, $named, $product->id, $product->base_unit)) {
                $rows[$lot->product_id] = [
                    'label' => $product->name, 'unit' => $product->base_unit,
                    'stock_qty' => Qty::num(Qty::milli($lot->getAttribute('remaining'))) ?? 0,
                ];
            }
        }

        return $rows;
    }

    /** @return array<int,array{label:string,debt_balance:int}> */
    public function debts(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'customers'), 403);
        $named = $q->customer === null ? null : AssistantNames::customers($user, $q->stallId, $q->customer)['ids'];
        $customers = CrmAccess::scope(Customer::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($named !== null, fn ($b) => $b->whereKey($named))
            ->with('stall:id,code')->get(['id', 'name', 'stall_id', 'debt_balance']);
        $rows = [];
        foreach ($customers as $customer) {
            $rows[$customer->id] = [
                'label' => $customer->name.' · '.$customer->stall->code, 'debt_balance' => $customer->debt_balance,
            ];
        }

        return $rows;
    }

    /**
     * So tên một lần trên cả danh mục để bảng bán hàng và bảng tồn lấy cùng một nhóm mặt hàng.
     *
     * @return list<int>|null
     */
    private static function productIds(SalesReportQuestion $query): ?array
    {
        return $query->product === null ? null : AssistantNames::products($query->product)['ids'];
    }

    /** @param list<int>|null $named */
    private static function matchesProduct(SalesReportQuestion $query, ?array $named, int $productId, string $unit): bool
    {
        return ($named === null || in_array($productId, $named, true))
            && ($query->unit === null || VietText::fold($unit) === VietText::fold($query->unit));
    }
}
