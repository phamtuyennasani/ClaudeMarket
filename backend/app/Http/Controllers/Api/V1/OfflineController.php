<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReceiptStatus;
use App\Http\Presenters\Present;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Services\ProductImage;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Bản chụp để app bán hàng, thu nợ và nhận hàng khi mất mạng.
 *
 * App tải lại mỗi khi có mạng (mở Bán hàng, sau khi gửi xong các giao dịch chờ, định kỳ) và
 * giữ trên máy. Lúc mất mạng, app lấy sản phẩm, lô, cách bán và nợ của khách từ bản này, trừ
 * dần theo các đơn, lần thu đang chờ gửi. Phiếu chờ nhận kèm sẵn lô sẽ sinh ra từ từng dòng,
 * để nhận hàng trên máy xong là bán được ngay. Máy chủ vẫn kiểm lại mọi thứ khi app gửi bù.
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
            ->with(['product.packagings', 'receipt', 'supplier', 'packagings'])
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
            'receipts' => $this->waitingReceipts($stall),
        ]);
    }

    /**
     * Phiếu chờ nhận của vựa như `GET /receipts/{id}`. Mỗi dòng thêm:
     * - `product`: sản phẩm kèm các quy cách đang dùng, để app thêm sản phẩm chưa còn hàng
     *   vào danh mục bán;
     * - `lot_preview`: lô sẽ sinh ra khi nhận đủ số trên phiếu với giá bán thương lái nhập sẵn
     *   (không có thì chưa có giá), cùng dạng một lô của `products.*.lots` (mã lô là số âm
     *   của mã dòng). App đổi số còn và giá theo số vựa nhận thật trên máy.
     *
     * @return array<int, array<string, mixed>>
     */
    private function waitingReceipts(Stall $stall): array
    {
        $receipts = Receipt::query()
            ->where('stall_id', $stall->id)
            ->where('status', ReceiptStatus::Waiting)
            ->with(['lines.product.packagings', 'lines.supplier', 'lots'])
            ->orderBy('id')
            ->get();

        return $receipts->map(function (Receipt $receipt): array {
            $data = Present::receipt($receipt, detail: true);
            $lines = $receipt->lines->keyBy('id');

            foreach ($data['lines'] as $i => $line) {
                /** @var ReceiptLine $model */
                $model = $lines->get($line['id']);
                /** @var Collection<int, ProductPackaging> $packagings */
                $packagings = $model->product->packagings->where('is_active', true)->values();
                $data['lines'][$i]['product'] = [
                    'id' => $model->product_id,
                    'name' => $model->product->name,
                    'base_unit' => $model->product->base_unit,
                    'image_url' => ProductImage::urlFor($model->product),
                    'packagings' => $packagings->map(fn (ProductPackaging $p): array => [
                        'id' => $p->id,
                        'label' => $p->label,
                        'unit_name' => $p->unit_name,
                        'base_qty' => Qty::num($p->base_qty),
                    ])->all(),
                ];
                $data['lines'][$i]['lot_preview'] = $this->lotPreview($receipt, $model, $model->default_sale_price, $packagings);
            }

            return $data;
        })->all();
    }

    /**
     * Lô sẽ sinh ra từ dòng [line] khi nhận đủ số trên phiếu, chưa ghi vào cơ sở dữ liệu.
     *
     * @param  Collection<int, ProductPackaging>  $packagings
     * @return array<string, mixed>
     */
    private function lotPreview(Receipt $receipt, ReceiptLine $line, ?int $price, Collection $packagings): array
    {
        $base = Qty::toBase($line->expected_qty, $line->unit_base_qty);
        $lot = new Lot;
        $lot->forceFill([
            'id' => -$line->id,
            'stall_id' => $receipt->stall_id,
            'product_id' => $line->product_id,
            'supplier_id' => $line->supplier_id,
            'bao_price' => $line->bao_price,
            'cost_price' => $line->cost_price,
            'receipt_id' => $receipt->id,
            'receipt_line_id' => $line->id,
            'packaging_id' => $line->packaging_id,
            'packaging_label' => $line->packaging_label,
            'unit_name' => $line->unit_name,
            'unit_base_qty' => $line->unit_base_qty,
            'received_at' => now(),
            'received_qty' => $base,
            'adjusted_qty' => 0,
            'remaining_qty' => $base,
            'default_sale_price' => $price,
        ]);
        $lot->setRelation('product', $line->product);
        $lot->setRelation('receipt', $receipt);
        $lot->setRelation('supplier', $line->supplier);
        $lot->setRelation('packagings', new EloquentCollection);

        return SellController::lotEntries(collect([$lot]), $packagings)[0];
    }
}
