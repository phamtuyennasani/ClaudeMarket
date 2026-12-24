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
 * Số tiền bằng giá vốn nhân số thực nhận sau điều chỉnh. Đánh dấu là trả xong cả khoản: trả ít hơn thì phần chênh
 * là nhà cung cấp bớt, không còn nợ. Khoản bớt không đổi giá vốn của các lô.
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
                'sp.id', 'sp.amount', 'sp.discount_amount', 'sp.paid_on', 'sp.payment_method', 'sp.note', 'sp.paid_by')
            ->select([
                'lots.receipt_id', 'lots.supplier_id', 'receipts.code', 'receipts.stall_id', 'receipts.received_at',
                'sp.id as payment_id', 'sp.amount as paid_amount', 'sp.discount_amount', 'sp.paid_on', 'sp.payment_method as paid_method',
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
            // Khoản đã trả: amount là số thực trả, đây là phần nhà cung cấp bớt.
            'discount_amount' => $status === 'paid' ? (int) $row->discount_amount : 0,
            'payment_id' => $row->payment_id === null ? null : (int) $row->payment_id,
            'paid_on' => $row->paid_on === null ? null : substr((string) $row->paid_on, 0, 10),
            'paid_method' => $row->paid_method,
            'paid_method_label' => $row->paid_method === null ? null : PaymentMethod::from((string) $row->paid_method)->label(),
            'paid_note' => $row->paid_note,
            'paid_by_name' => $payerName,
        ];
    }

    /** Khoản của nhà cung cấp này trên phiếu đã đánh dấu trả: giá vốn bị khóa, điều chỉnh tồn thì chỉ đổi được tồn. */
    public static function isPaid(int $receiptId, ?int $supplierId): bool
    {
        return $supplierId !== null
            && SupplierPayment::query()->where('receipt_id', $receiptId)->where('supplier_id', $supplierId)->exists();
    }

    /**
     * Đánh dấu đã trả nhiều khoản trong một lần.
     *
     * paid_amount là số thực trả, bỏ trống thì trả đúng số phải trả; ít hơn thì phần chênh ghi là nhà cung cấp bớt.
     * owed_amount là số phải trả người bấm đang thấy: giá vốn hoặc tồn vừa đổi làm số này khác thì không ghi, để
     * phần chênh không bị hiểu nhầm là khoản bớt.
     *
     * @param  array<int, array{receipt_id: int, supplier_id: int, paid_amount?: int|null, owed_amount?: int|null}>  $items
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

                $owed = (int) $lots->sum(fn (Lot $lot): int => (int) self::lotValue($lot, $lot->cost_price));
                if (isset($item['owed_amount']) && (int) $item['owed_amount'] !== $owed) {
                    throw DomainException::conflict(
                        $label.': số phải trả vừa đổi thành '.self::money($owed).'. Tải lại trang rồi đánh dấu lại.',
                        'PAYABLE_AMOUNT_CHANGED',
                    );
                }

                $amount = isset($item['paid_amount']) ? (int) $item['paid_amount'] : $owed;
                if ($amount > $owed) {
                    throw DomainException::invalid($label.': số thực trả không được lớn hơn số phải trả '.self::money($owed).'.', 'PAYABLE_OVERPAID');
                }
                $discount = $owed - $amount;

                $payments[] = $payment = SupplierPayment::create([
                    'receipt_id' => $receipt->id,
                    'supplier_id' => $supplier->id,
                    'amount' => $amount,
                    'discount_amount' => $discount,
                    'paid_on' => $paidOn,
                    'payment_method' => $method,
                    'note' => $note,
                    'paid_by' => $actor->id,
                ]);

                Activity::log($receipt->stall_id, $actor, 'payable.paid', $payment, [
                    'receipt_id' => $receipt->id, 'supplier_id' => $supplier->id, 'amount' => $amount,
                    'discount_amount' => $discount, 'paid_on' => $paidOn, 'payment_method' => $method->value,
                ], $label, 'Chưa trả', 'Đã trả '.self::money($amount).', '.mb_strtolower($method->label())
                    .($discount > 0 ? ', được bớt '.self::money($discount) : ''));
            }

            return $payments;
        });
    }

    /** Bỏ đánh dấu đã trả, bắt buộc có lý do. Giá vốn và số thực nhận của các lô liên quan sửa lại được. */
    public function unmark(User $actor, SupplierPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($actor, $payment, $reason) {
            $receipt = Receipt::query()->whereKey($payment->receipt_id)->lockForUpdate()->firstOrFail();
            CrmAccess::assertStall($actor, $receipt->stall_id);
            $supplier = Supplier::query()->find($payment->supplier_id);

            Activity::log($receipt->stall_id, $actor, 'payable.unpaid', $receipt, [
                'supplier_id' => $payment->supplier_id,
                'amount' => $payment->amount,
                'discount_amount' => $payment->discount_amount,
                'paid_on' => $payment->paid_on->format('Y-m-d'),
                'payment_method' => $payment->payment_method->value,
                'reason' => $reason,
            ], $receipt->code.', '.($supplier->name ?? ''), 'Đã trả '.self::money($payment->amount)
                .($payment->discount_amount > 0 ? ', được bớt '.self::money($payment->discount_amount) : ''), 'Chưa trả. Lý do: '.$reason);

            $payment->delete();
        });
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }
}
