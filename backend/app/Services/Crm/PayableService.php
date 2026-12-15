<?php

namespace App\Services\Crm;

use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Activity;
use App\Support\MarketTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Công nợ nhà cung cấp. Một khoản phải trả là toàn bộ hàng của một nhà cung cấp trên một phiếu đã nhận.
 * Số tiền bằng giá vốn nhân số thực nhận sau điều chỉnh. Chỉ đánh dấu trả đủ cả khoản.
 */
class PayableService
{
    /** Biểu thức SQL tính tiền của một lô theo giá vốn. */
    public const AMOUNT_SQL = 'ROUND((lots.received_qty + lots.adjusted_qty) * lots.cost_price / lots.unit_base_qty)';

    /** Tiền của một lô theo một đơn giá của quy cách nhập, tính trên số thực nhận sau điều chỉnh. */
    public static function lotValue(Lot $lot, ?int $unitPrice): ?int
    {
        if ($unitPrice === null || $lot->unit_base_qty <= 0) {
            return null;
        }

        return (int) round($lot->netReceivedQty() * $unitPrice / $lot->unit_base_qty);
    }

    /**
     * Truy vấn gom các khoản phải trả: mỗi dòng là một cặp phiếu và nhà cung cấp.
     * Cột status: paid (đã đánh dấu), waiting (còn dòng thiếu giá vốn), unpaid.
     */
    public function query(): Builder
    {
        return DB::table('lots')
            ->join('receipts', 'receipts.id', '=', 'lots.receipt_id')
            ->leftJoin('supplier_payments as sp', function ($join) {
                $join->on('sp.receipt_id', '=', 'lots.receipt_id')->on('sp.supplier_id', '=', 'lots.supplier_id');
            })
            ->whereNotNull('lots.supplier_id')
            ->groupBy('lots.receipt_id', 'lots.supplier_id', 'receipts.code', 'receipts.stall_id', 'receipts.received_at',
                'sp.id', 'sp.amount', 'sp.paid_on', 'sp.payment_method', 'sp.note', 'sp.paid_by')
            ->select([
                'lots.receipt_id', 'lots.supplier_id', 'receipts.code', 'receipts.stall_id', 'receipts.received_at',
                'sp.id as payment_id', 'sp.amount as paid_amount', 'sp.paid_on', 'sp.payment_method as paid_method',
                'sp.note as paid_note', 'sp.paid_by',
                DB::raw('COUNT(lots.id) as lines_count'),
                DB::raw('SUM(CASE WHEN lots.cost_price IS NULL THEN 1 ELSE 0 END) as missing_cost'),
                DB::raw('SUM('.self::AMOUNT_SQL.') as amount'),
            ]);
    }

    /**
     * Các khoản của một phiếu, dùng ở trang chi tiết phiếu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forReceipt(Receipt $receipt): array
    {
        $suppliers = Supplier::query()->pluck('name', 'id');

        return $this->query()->where('lots.receipt_id', $receipt->id)->orderBy('lots.supplier_id')->get()
            ->map(fn (\stdClass $row): array => self::present($row, (string) ($suppliers[$row->supplier_id] ?? '')))
            ->all();
    }

    /** @return array<string, mixed> */
    public static function present(\stdClass $row, string $supplierName, ?string $payerName = null): array
    {
        $status = $row->payment_id !== null ? 'paid' : ((int) $row->missing_cost > 0 ? 'waiting' : 'unpaid');

        return [
            'receipt_id' => (int) $row->receipt_id,
            'receipt_code' => $row->code,
            'stall_id' => (int) $row->stall_id,
            'supplier_id' => (int) $row->supplier_id,
            'supplier_name' => $supplierName,
            'received_at' => $row->received_at === null ? null : MarketTime::iso(new \DateTimeImmutable($row->received_at.' UTC')),
            'lines_count' => (int) $row->lines_count,
            'status' => $status,
            'amount' => match ($status) {
                'paid' => (int) $row->paid_amount,
                'waiting' => null,
                default => (int) round((float) $row->amount),
            },
            'payment_id' => $row->payment_id === null ? null : (int) $row->payment_id,
            'paid_on' => $row->paid_on === null ? null : substr((string) $row->paid_on, 0, 10),
            'paid_method' => $row->paid_method,
            'paid_method_label' => $row->paid_method === null ? null : PaymentMethod::from((string) $row->paid_method)->label(),
            'paid_note' => $row->paid_note,
            'paid_by_name' => $payerName,
        ];
    }

    /** Khoản của nhà cung cấp này trên phiếu đã đánh dấu trả: giá vốn và tồn của các lô liên quan bị khóa. */
    public static function isPaid(int $receiptId, ?int $supplierId): bool
    {
        return $supplierId !== null
            && SupplierPayment::query()->where('receipt_id', $receiptId)->where('supplier_id', $supplierId)->exists();
    }

    /**
     * Đánh dấu đã trả nhiều khoản trong một lần.
     *
     * @param  array<int, array{receipt_id: int, supplier_id: int}>  $items
     * @return array<int, SupplierPayment>
     */
    public function markPaid(User $actor, array $items, string $paidOn, ?string $note, PaymentMethod $method = PaymentMethod::Cash): array
    {
        return DB::transaction(function () use ($actor, $items, $paidOn, $note, $method) {
            $payments = [];

            foreach ($items as $item) {
                $receipt = Receipt::query()->whereKey((int) $item['receipt_id'])->lockForUpdate()->first();
                $supplier = Supplier::query()->find((int) $item['supplier_id']);
                if ($receipt === null || $supplier === null) {
                    throw new DomainException('Không tìm thấy khoản phải trả này.', 'PAYABLE_NOT_FOUND', 404);
                }
                CrmAccess::assertStall($actor, $receipt->stall_id);

                $label = $receipt->code.', '.$supplier->name;
                $lots = Lot::query()->where('receipt_id', $receipt->id)->where('supplier_id', $supplier->id)->lockForUpdate()->get();

                if ($lots->isEmpty()) {
                    throw DomainException::invalid($label.': chưa có hàng nào được nhận.', 'PAYABLE_EMPTY');
                }
                if (self::isPaid($receipt->id, $supplier->id)) {
                    throw DomainException::conflict($label.': khoản này đã được đánh dấu trả.', 'PAYABLE_ALREADY_PAID');
                }
                if ($lots->contains(fn (Lot $lot): bool => $lot->cost_price === null)) {
                    throw DomainException::invalid($label.': còn dòng chưa có giá vốn nên chưa tính được số tiền.', 'PAYABLE_MISSING_COST');
                }

                $amount = (int) $lots->sum(fn (Lot $lot): int => (int) self::lotValue($lot, $lot->cost_price));

                $payments[] = $payment = SupplierPayment::create([
                    'receipt_id' => $receipt->id,
                    'supplier_id' => $supplier->id,
                    'amount' => $amount,
                    'paid_on' => $paidOn,
                    'payment_method' => $method,
                    'note' => $note,
                    'paid_by' => $actor->id,
                ]);

                Activity::log($receipt->stall_id, $actor, 'payable.paid', $payment, [
                    'receipt_id' => $receipt->id, 'supplier_id' => $supplier->id, 'amount' => $amount, 'paid_on' => $paidOn,
                    'payment_method' => $method->value,
                ], $label, 'Chưa trả', 'Đã trả '.number_format($amount, 0, ',', '.').'đ, '.mb_strtolower($method->label()));
            }

            return $payments;
        });
    }

    /** Bỏ đánh dấu đã trả, bắt buộc có lý do. Giá vốn và tồn của các lô liên quan được mở khóa. */
    public function unmark(User $actor, SupplierPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($actor, $payment, $reason) {
            $receipt = Receipt::query()->whereKey($payment->receipt_id)->lockForUpdate()->firstOrFail();
            CrmAccess::assertStall($actor, $receipt->stall_id);
            $supplier = Supplier::query()->find($payment->supplier_id);

            Activity::log($receipt->stall_id, $actor, 'payable.unpaid', $receipt, [
                'supplier_id' => $payment->supplier_id,
                'amount' => $payment->amount,
                'paid_on' => $payment->paid_on->format('Y-m-d'),
                'payment_method' => $payment->payment_method->value,
                'reason' => $reason,
            ], $receipt->code.', '.($supplier->name ?? ''), 'Đã trả '.number_format($payment->amount, 0, ',', '.').'đ', 'Chưa trả. Lý do: '.$reason);

            $payment->delete();
        });
    }
}
