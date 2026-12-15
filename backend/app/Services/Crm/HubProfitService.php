<?php

namespace App\Services\Crm;

use App\Enums\ReceiptStatus;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\User;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonImmutable;

/**
 * Lợi nhuận thương lái theo lô: (giá cho lái − giá vốn) × số thực nhận sau điều chỉnh.
 * Lô thiếu giá cho lái hoặc giá vốn là "thiếu giá" (profit = null), không bao giờ tính là 0.
 *
 * @phpstan-type HubSummary array{lots_count: int, missing_prices: int, profit: int|null}
 * @phpstan-type HubRow array{lot_id: int, lot_code: string, receipt_id: int, receipt_code: string, received_date: string, stall_id: int, stall_name: string, product_id: int, product_name: string, supplier_id: int|null, supplier_name: string|null, net_received_qty: int|float, bao_value: int|null, cost_value: int|null, profit: int|null, price_status: string}
 */
class HubProfitService
{
    /**
     * Tổng lợi nhuận chỉ cộng lô đủ giá; missing_prices cho biết tổng còn thiếu bao nhiêu lô.
     * Ngày nhận là ngày lịch của phiếu theo giờ nghiệp vụ, không phải ngày lập phiếu hay ngày ca.
     *
     * @param  array{stall_id?: int, product_id?: int, supplier_id?: int, from?: string, to?: string}  $filters
     * @return array{rows: array<int, HubRow>, summary: HubSummary, by_stall: array<int, array<string, mixed>>, by_day: array<int, array<string, mixed>>, by_supplier: array<int, array<string, mixed>>, by_product: array<int, array<string, mixed>>}
     */
    public function report(User $user, array $filters = []): array
    {
        if (! CrmAccess::canView($user, 'reports_hub') || ! CrmAccess::seesCost($user)) {
            throw DomainException::forbidden('Tài khoản của bạn không có quyền xem lợi nhuận thương lái.', 'HUB_PROFIT_FORBIDDEN');
        }

        $query = CrmAccess::scope(Lot::query(), $user)
            ->whereHas('receipt', function ($q) use ($filters) {
                $q->whereIn('status', [ReceiptStatus::Short, ReceiptStatus::Received, ReceiptStatus::Completed])->whereNotNull('received_at');
                if (isset($filters['from'])) {
                    $q->where('received_at', '>=', CarbonImmutable::parse($filters['from'], MarketTime::tz())->startOfDay()->utc());
                }
                if (isset($filters['to'])) {
                    $q->where('received_at', '<', CarbonImmutable::parse($filters['to'], MarketTime::tz())->startOfDay()->addDay()->utc());
                }
            });
        foreach (['stall_id', 'product_id', 'supplier_id'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }

        $rows = $query->with(['receipt', 'stall', 'product', 'supplier'])->orderBy('id')->get()->map(function (Lot $lot): array {
            $bao = PayableService::lotValue($lot, $lot->bao_price);
            $cost = PayableService::lotValue($lot, $lot->cost_price);

            return [
                'lot_id' => $lot->id,
                'lot_code' => $lot->code,
                'receipt_id' => $lot->receipt_id,
                'receipt_code' => $lot->receipt->code,
                'received_date' => MarketTime::local($lot->receipt->received_at)->toDateString(),
                'stall_id' => $lot->stall_id,
                'stall_name' => $lot->stall->name,
                'product_id' => $lot->product_id,
                'product_name' => $lot->product->name,
                'supplier_id' => $lot->supplier_id,
                'supplier_name' => $lot->supplier?->name,
                'net_received_qty' => Qty::num($lot->netReceivedQty()),
                'bao_value' => $bao,
                'cost_value' => $cost,
                'profit' => $bao === null || $cost === null ? null : $bao - $cost,
                'price_status' => $bao === null || $cost === null ? 'missing' : 'complete',
            ];
        });

        $summarize = static fn ($items): array => [
            'lots_count' => $items->count(),
            'missing_prices' => $items->whereNull('profit')->count(),
            'profit' => $items->whereNotNull('profit')->isEmpty() ? null : $items->sum('profit'),
        ];

        return [
            'rows' => $rows->all(),
            'summary' => $summarize($rows),
            'by_stall' => $rows->groupBy('stall_id')->map(fn ($items, $id): array => ['stall_id' => $id, 'stall_name' => $items->first()['stall_name']] + $summarize($items))->values()->all(),
            'by_day' => $rows->groupBy('received_date')->sortKeys()->map(fn ($items, $date): array => ['date' => $date] + $summarize($items))->values()->all(),
            'by_supplier' => $rows->groupBy('supplier_id')->map(fn ($items, $id): array => ['supplier_id' => $id === '' ? null : $id, 'supplier_name' => $items->first()['supplier_name']] + $summarize($items))->values()->all(),
            'by_product' => $rows->groupBy('product_id')->map(fn ($items, $id): array => ['product_id' => $id, 'product_name' => $items->first()['product_name']] + $summarize($items))->values()->all(),
        ];
    }
}
