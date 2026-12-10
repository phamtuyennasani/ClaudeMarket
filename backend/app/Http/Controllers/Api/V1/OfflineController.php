<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Presenters\Present;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\ProductPackaging;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Bản chụp để app bán hàng và thu nợ khi mất mạng.
 *
 * App tải lại mỗi khi có mạng (mở Bán hàng, sau khi gửi xong các giao dịch chờ) và giữ trên
 * máy. Lúc mất mạng, app lấy sản phẩm, lô, cách bán và nợ của khách từ bản này, trừ dần theo
 * các đơn, lần thu đang chờ gửi. Máy chủ vẫn kiểm lại mọi thứ khi app gửi bù.
 */
class OfflineController extends ApiController
{
    public function snapshot(Request $request): JsonResponse
    {
        $stall = $this->stall($request);

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('remaining_qty', '>', 0)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->with(['product.packagings', 'receipt'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $products = $lots->groupBy('product_id')
            ->map(function (Collection $group): array {
                /** @var Lot $first */
                $first = $group->first();
                /** @var Collection<int, ProductPackaging> $packagings */
                $packagings = $first->product->packagings->where('is_active', true)->values();

                return [
                    ...SellController::productSummary($group),
                    'packagings' => $packagings->map(fn (ProductPackaging $p): array => [
                        'id' => $p->id,
                        'label' => $p->label,
                        'unit_name' => $p->unit_name,
                        'base_qty' => Qty::num($p->base_qty),
                    ])->all(),
                    'lots' => SellController::lotEntries($group, $packagings),
                ];
            })
            ->sortBy('id')
            ->values();

        $customers = Customer::query()
            ->where('stall_id', $stall->id)
            ->where('is_active', true)
            ->with(['lastDebtSale', 'lastCollection'])
            ->orderByDesc('debt_balance')
            ->orderBy('name')
            ->get();

        return response()->json([
            'server_time' => MarketTime::iso(now()),
            'stall_id' => $stall->id,
            'products' => $products->all(),
            'customers' => $customers->map(fn (Customer $c): array => Present::customer($c))->all(),
        ]);
    }
}
