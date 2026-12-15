<?php

namespace App\Http\Controllers\Crm\System;

use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\BankTransfer;
use App\Services\Activity;
use App\Services\BankTransferService;
use App\Support\MarketTime;
use App\Support\SepayWebhook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chuyển khoản: thiết lập webhook SePay (địa chỉ nhận, khóa bí mật) và nhật ký các giao dịch
 * ngân hàng SePay đã báo về, khớp hay chưa khớp mã đơn, mã thu nợ. Chỉ thương lái.
 */
class TransferController extends CrmController
{
    private const STATUSES = [BankTransfer::MATCHED, BankTransfer::UNMATCHED, BankTransfer::OUTGOING];

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : null;

        $page = BankTransfer::query()
            ->with(['stall', 'sale.customer', 'collection.customer'])
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $items = collect($page->items());
        $saleTotals = self::receivedBy('sale_id', $items->pluck('sale_id'));
        $collectionTotals = self::receivedBy('debt_collection_id', $items->pluck('debt_collection_id'));
        $key = SepayWebhook::key();

        return Inertia::render('crm/transfers/Index', [
            'webhook' => [
                'url' => SepayWebhook::url(),
                'key' => $key,
                'key_created_at' => $key === null ? null : MarketTime::iso(SepayWebhook::keyCreatedAt()),
                'last_received_at' => MarketTime::iso(SepayWebhook::lastReceivedAt()),
            ],
            'transfers' => [
                'data' => $items->map(fn (BankTransfer $t): array => self::row($t, $saleTotals, $collectionTotals))->all(),
                'meta' => Present::meta($page),
            ],
            'counts' => [
                'all' => BankTransfer::query()->count(),
                BankTransfer::MATCHED => BankTransfer::query()->where('status', BankTransfer::MATCHED)->count(),
                BankTransfer::UNMATCHED => BankTransfer::query()->where('status', BankTransfer::UNMATCHED)->count(),
                BankTransfer::OUTGOING => BankTransfer::query()->where('status', BankTransfer::OUTGOING)->count(),
            ],
            'status' => $status,
        ]);
    }

    /** Tạo khóa mới: khóa cũ thôi dùng được ngay, phải dán khóa mới vào SePay. */
    public function generateKey(Request $request): RedirectResponse
    {
        $had = SepayWebhook::key() !== null;
        SepayWebhook::generate();
        Activity::log(null, $this->user($request), 'settings.sepay_key', null, [], 'Khóa webhook SePay',
            $had ? 'Khóa cũ' : 'Chưa có', 'Khóa mới');

        return back()->with('success', $had
            ? 'Đã tạo khóa mới. Dán khóa này vào webhook trên SePay, khóa cũ không dùng được nữa.'
            : 'Đã tạo khóa. Dán địa chỉ và khóa này vào webhook trên SePay.');
    }

    /** Tắt nhận webhook: SePay gửi tới sẽ bị từ chối cho tới khi tạo khóa mới. */
    public function disable(Request $request): RedirectResponse
    {
        if (SepayWebhook::key() === null) {
            return back()->with('success', 'Webhook SePay đang tắt.');
        }

        SepayWebhook::disable();
        Activity::log(null, $this->user($request), 'settings.sepay_key', null, [], 'Khóa webhook SePay', 'Đang dùng', 'Đã tắt');

        return back()->with('success', 'Đã tắt nhận webhook SePay.');
    }

    /**
     * Tổng tiền đã khớp mã của từng chứng từ (đơn hoặc lần thu) có mặt trong trang: một chứng từ
     * có thể nhận nhiều lần chuyển (khách chuyển thiếu rồi chuyển thêm).
     *
     * @param  Collection<int, int|null>  $ids
     * @return Collection<int, int>
     */
    private static function receivedBy(string $column, Collection $ids): Collection
    {
        $ids = $ids->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return BankTransfer::query()
            ->where('status', BankTransfer::MATCHED)
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->selectRaw($column.' as doc_id, sum(amount) as total')
            ->pluck('total', 'doc_id')
            ->map(fn ($total): int => (int) $total);
    }

    /**
     * @param  Collection<int, int>  $saleTotals
     * @param  Collection<int, int>  $collectionTotals
     * @return array<string, mixed>
     */
    private static function row(BankTransfer $t, Collection $saleTotals, Collection $collectionTotals): array
    {
        $sale = $t->sale;
        $collection = $t->collection;

        return [
            'id' => $t->id,
            'provider_id' => $t->provider_id,
            'is_test' => $t->provider === BankTransferService::TEST_PROVIDER,
            'transacted_at' => MarketTime::iso($t->transacted_at ?? $t->created_at),
            'gateway' => $t->gateway,
            'account_number' => $t->account_number,
            'amount' => $t->amount,
            'transfer_type' => $t->transfer_type,
            'content' => $t->content,
            'reference_code' => $t->reference_code,
            'status' => $t->status,
            'matched_code' => $t->matched_code,
            'stall' => $t->stall === null ? null : CrmPresent::stallRef($t->stall),
            'sale' => $sale === null ? null : [
                'id' => $sale->id,
                'code' => $sale->code,
                'customer_label' => $sale->customer?->name ?? 'Khách lẻ',
                'expected_amount' => $sale->cash_given,
                'received_amount' => $saleTotals->get($sale->id, 0),
            ],
            'collection' => $collection === null ? null : [
                'id' => $collection->id,
                'code' => $collection->code,
                'customer_id' => $collection->customer_id,
                'customer_label' => $collection->customer?->name,
                'expected_amount' => $collection->amount,
                'received_amount' => $collectionTotals->get($collection->id, 0),
            ],
        ];
    }
}
