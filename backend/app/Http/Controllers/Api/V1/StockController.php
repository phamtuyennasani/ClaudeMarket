<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Services\Activity;
use App\Services\LotStats;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockController extends ApiController
{
    public function __construct(private readonly LotStats $lotStats) {}

    /** Tồn kho của sạp: số trên sổ theo sản phẩm và từng lô còn hàng. */
    public function index(Request $request): JsonResponse
    {
        $lots = Lot::query()
            ->where('stall_id', $this->stall($request)->id)
            ->where('remaining_qty', '>', 0)
            ->with(['product', 'receipt'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $presented = $lots->map(fn (Lot $l): array => Present::lot($l));
        $aging = $presented->where('is_aging', true)->values();

        $products = $lots->groupBy('product_id')
            ->map(function (Collection $group) use ($presented): array {
                $ids = $group->pluck('id')->all();

                return [
                    ...SellController::productSummary($group),
                    'lots' => $presented->whereIn('id', $ids)->values()->all(),
                ];
            })
            ->sortBy('id')
            ->values();

        return response()->json([
            'summary' => [
                'lots_count' => $lots->count(),
                'products_count' => $products->count(),
                'aging_lots_count' => $aging->count(),
                'aging_lots' => $aging->take(5)->map(fn (array $l): array => [
                    'id' => $l['id'],
                    'product_name' => $l['product_name'],
                    'received_at' => $l['received_at'],
                    'age_days' => $l['age_days'],
                ])->all(),
                'no_price_lots_count' => $lots->filter(fn (Lot $l): bool => $l->default_sale_price === null || $l->default_sale_price <= 0)->count(),
            ],
            'data' => $products->all(),
        ]);
    }

    public function show(Request $request, int $lot): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($request, $lot))]);
    }

    /** Đổi giá bán mặc định của lô. Giá mới chỉ áp dụng cho đơn tạo sau. */
    public function updateDefaultPrice(Request $request, int $lot): JsonResponse
    {
        $data = $request->validate([
            'default_sale_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        $stall = $this->stall($request);

        $model = DB::transaction(function () use ($stall, $lot, $data, $request) {
            $model = Lot::query()->where('stall_id', $stall->id)->whereKey($lot)->lockForUpdate()->first();

            if ($model === null) {
                throw new DomainException('Không tìm thấy lô này.', 'LOT_NOT_FOUND', 404);
            }

            if ($model->remaining_qty <= 0) {
                throw DomainException::conflict('Lô đã hết hàng nên không đổi giá bán mặc định nữa.', 'LOT_EMPTY');
            }

            $before = $model->default_sale_price;
            $model->default_sale_price = (int) $data['default_sale_price'];
            $model->save();

            Activity::log($stall->id, $this->user($request), 'lot.default_price_changed', $model, [
                'before' => $before,
                'after' => $model->default_sale_price,
            ]);

            return $model;
        });

        $fresh = $this->find($request, $model->id);

        return response()->json([
            'data' => $this->present($fresh),
            'below_bao_price' => $fresh->bao_price !== null && $fresh->default_sale_price < $fresh->bao_price,
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Lot $lot): array
    {
        $stat = $this->lotStats->forLots([$lot->id])[$lot->id];
        $summary = $this->lotStats->summarize($lot, $stat);
        $shrink = $lot->received_qty - $stat['sold_base_qty'] - $lot->remaining_qty;

        return [
            ...Present::lot($lot),
            ...$summary,
            'shrink_qty' => Qty::num(max($shrink, 0)),
            'can_change_default_price' => $lot->remaining_qty > 0,
        ];
    }

    private function find(Request $request, int $id): Lot
    {
        $lot = Lot::query()
            ->where('stall_id', $this->stall($request)->id)
            ->with(['product', 'receipt'])
            ->find($id);

        if ($lot === null) {
            throw new DomainException('Không tìm thấy lô này.', 'LOT_NOT_FOUND', 404);
        }

        return $lot;
    }
}
