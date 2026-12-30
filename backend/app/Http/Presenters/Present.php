<?php

namespace App\Http\Presenters;

use App\Enums\ReceiptStatus;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\PaymentProof;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineMedia;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\ShiftExpense;
use App\Models\Stall;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CustomerImage;
use App\Services\ProductImage;
use App\Support\Banks;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Dựng dữ liệu JSON trả cho app. Tiền là số nguyên đồng, số lượng là số thập phân,
 * thời gian là ISO 8601 theo giờ nghiệp vụ.
 */
final class Present
{
    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => VietText::initials($user->name),
            'phone' => $user->phone,
            'role' => $user->role->value,
        ];
    }

    /** @return array<string, mixed> */
    public static function stall(Stall $stall): array
    {
        return ['id' => $stall->id, 'code' => $stall->code, 'name' => $stall->name];
    }

    /**
     * Tài khoản nhận chuyển khoản của vựa (thương lái nhập ở CRM), để app tạo mã QR.
     * Chưa nhập đủ ngân hàng và số tài khoản thì null.
     *
     * @return array{bin: string, code: string, short_name: string, name: string, account_no: string, account_name: string|null}|null
     */
    public static function stallBank(Stall $stall): ?array
    {
        $bank = Banks::find($stall->bank_bin);
        if ($bank === null || $stall->bank_account_no === null || $stall->bank_account_no === '') {
            return null;
        }

        return [...$bank, 'account_no' => $stall->bank_account_no, 'account_name' => $stall->bank_account_name];
    }

    /**
     * Ca làm việc. Ca đang mở chưa có số chốt: truyền [$stats] (MetricsService::forShift)
     * để có số đơn, doanh thu, tiền đã thu tính tới lúc này thay vì null.
     * Nạp sẵn `counts.lot.product` và `spoils.lot.product` thì có thêm hao hụt theo từng đơn vị gốc.
     *
     * @param  array{orders_count: int, revenue: int, collected: int}|null  $stats
     * @return array<string, mixed>
     */
    public static function shift(Shift $shift, ?array $stats = null): array
    {
        $open = $shift->isOpen();

        return [
            'id' => $shift->id,
            'work_date' => $shift->work_date->toDateString(),
            'label' => $shift->label(),
            // Loại ca: full (cả ngày, vựa 1 ca), morning, night. Giờ bắt đầu, kết thúc theo lịch; ca cả ngày để null.
            'slot' => $shift->slot->value,
            'starts_at' => MarketTime::iso($shift->slot->startsAt($shift->day())),
            'ends_at' => MarketTime::iso($shift->slot->endsAt($shift->day())),
            // Từ lúc này thì chốt được.
            'due_at' => MarketTime::iso($shift->dueAt()),
            'status' => $shift->status->value,
            'opened_at' => MarketTime::iso($shift->opened_at),
            'closed_at' => MarketTime::iso($shift->closed_at),
            'closed_by' => $shift->relationLoaded('closer') && $shift->closer !== null ? $shift->closer->name : null,
            'orders_count' => $stats['orders_count'] ?? ($open ? (int) $shift->order_seq : $shift->orders_count),
            'next_order_no' => $open ? (int) $shift->order_seq + 1 : null,
            'revenue' => $stats['revenue'] ?? $shift->revenue,
            'collected' => $stats['collected'] ?? $shift->collected,
            // Các khoản vựa chi trong ca, ghi lúc chốt; ca đang mở chưa có.
            'expenses_total' => (int) $shift->expenses_total,
            'expenses' => $shift->relationLoaded('expenses') ? self::shiftExpenses($shift) : null,
            // Tổng hao hụt cộng mọi đơn vị gốc (kg lẫn bó): chỉ dùng để biết có hao hụt hay không.
            // Hiện số thì dùng shrink_by_unit.
            'shrink_qty' => Qty::num($shift->shrink_qty),
            'shrink_by_unit' => $shift->relationLoaded('counts') ? self::shrinkByUnit($shift) : null,
            // Ghi chú của vựa cho cả ca, gửi lúc chốt. Ca đang mở để null: ghi chú còn nháp nằm ở expense_draft.
            'close_note' => $open ? null : $shift->close_note,
        ] + self::shiftConfirmation($shift);
    }

    /**
     * Phần thương lái xác nhận ca. confirm_status: null khi ca còn mở, "pending" khi đã chốt và chờ xác nhận,
     * "confirmed" khi thương lái đã nhận tiền và xác nhận. Tiền phải nộp (due_amount, tiền báo cáo) là tiền đã thu
     * của ca trừ tổng chi của vựa.
     *
     * @return array<string, mixed>
     */
    private static function shiftConfirmation(Shift $shift): array
    {
        $open = $shift->isOpen();
        $confirmed = $shift->confirmed_at !== null;
        $due = $open ? null : $shift->dueAmount();

        return [
            'confirm_status' => $open ? null : ($confirmed ? 'confirmed' : 'pending'),
            'due_amount' => $due,
            'received_amount' => $confirmed ? $shift->received_amount : null,
            'confirm_diff' => $confirmed ? (int) $shift->received_amount - (int) $due : null,
            'confirm_note' => $shift->confirm_note,
            'confirmed_at' => MarketTime::iso($shift->confirmed_at),
            'confirmed_by' => $shift->relationLoaded('confirmer') && $shift->confirmer !== null ? $shift->confirmer->name : null,
        ];
    }

    /**
     * Các khoản chi của ca theo thứ tự vựa nhập: kind là loading (bốc xếp), freight (cước xe), wage (lương)
     * hoặc other (khoản khác, name do vựa đặt).
     *
     * @return list<array{id: int, kind: string, name: string, amount: int, note: string|null}>
     */
    private static function shiftExpenses(Shift $shift): array
    {
        return array_values($shift->expenses->map(fn (ShiftExpense $e): array => [
            'id' => $e->id,
            'kind' => $e->kind->value,
            'name' => $e->name,
            'amount' => $e->amount,
            'note' => $e->note,
        ])->all());
    }

    /**
     * Khoản chi vựa lưu nháp cho ca đang mở (nút "Lưu nháp" ở màn chốt ca); `null` khi chưa lưu lần nào.
     * Khoản khác có thể còn thiếu tên hoặc số tiền: lúc chốt app gửi lại đủ trong `expenses` của lệnh chốt.
     * note là ghi chú chốt ca lưu cùng bản nháp. saved_by là tên người lưu gần nhất (nạp sẵn `draftSaver` để khỏi
     * truy vấn thêm).
     *
     * @return array{expenses: list<array{kind: string, name: string, amount: int, note: string|null}>, total: int, note: string|null, saved_at: string|null, saved_by: string|null}|null
     */
    public static function expenseDraft(Shift $shift): ?array
    {
        if ($shift->expense_draft_at === null) {
            return null;
        }

        $expenses = [];
        foreach ((array) $shift->expense_draft as $row) {
            $expenses[] = [
                'kind' => (string) $row['kind'],
                'name' => (string) ($row['name'] ?? ''),
                'amount' => (int) $row['amount'],
                'note' => isset($row['note']) ? (string) $row['note'] : null,
            ];
        }

        return [
            'expenses' => $expenses,
            'total' => array_sum(array_column($expenses, 'amount')),
            'note' => $shift->close_note,
            'saved_at' => MarketTime::iso($shift->expense_draft_at),
            'saved_by' => $shift->draftSaver?->name,
        ];
    }

    /**
     * Ca của một đơn, gọn: {id, work_date, label "Ca dd/mm" hoặc "Ca sáng dd/mm", slot, is_open}. $detail thêm closed_at và
     * closer {id, name} (nạp sẵn `closer` để khỏi truy vấn thêm).
     *
     * @return array<string, mixed>
     */
    public static function shiftRef(Shift $shift, bool $detail = false): array
    {
        $data = [
            'id' => $shift->id,
            'work_date' => $shift->work_date->toDateString(),
            'label' => $shift->shortLabel(),
            'slot' => $shift->slot->value,
            'is_open' => $shift->isOpen(),
        ];

        if ($detail) {
            $data['closed_at'] = MarketTime::iso($shift->closed_at);
            $data['closer'] = $shift->closer === null ? null : ['id' => $shift->closer->id, 'name' => $shift->closer->name];
        }

        return $data;
    }

    /**
     * Hao hụt của ca (đếm thiếu lúc chốt và hàng hư bỏ khi phân lại), cộng theo đơn vị gốc của sản phẩm:
     * [{unit: "kg", qty: 4}, {unit: "bó", qty: 2}].
     *
     * @return array<int, array{unit: string, qty: int|float}>
     */
    public static function shrinkByUnit(Shift $shift): array
    {
        return $shift->counts->toBase()
            ->map(fn ($count): array => ['unit' => $count->lot->product->base_unit, 'qty' => $count->shrink_qty])
            ->concat($shift->spoils->toBase()->map(fn (LotRepack $r): array => ['unit' => $r->lot->product->base_unit, 'qty' => $r->spoiled_qty]))
            ->filter(fn (array $row): bool => $row['qty'] > 0)
            ->groupBy('unit')
            ->map(fn ($items, string $unit): array => ['unit' => $unit, 'qty' => Qty::num((int) $items->sum('qty'))])
            ->sortKeys()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public static function customer(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'initials' => VietText::initials($customer->name),
            'phone' => $customer->phone,
            'note' => $customer->note,
            'image_url' => CustomerImage::urlFor($customer),
            'debt_balance' => $customer->debt_balance,
            'opening_debt' => $customer->opening_debt,
            'last_collected_at' => MarketTime::iso($customer->last_collected_at),
            'is_active' => $customer->is_active,
            ...self::customerRecent($customer),
        ];
    }

    /**
     * Đơn ghi nợ và lần thu gần nhất, chỉ khi đã nạp sẵn `lastDebtSale` và `lastCollection`
     * (danh sách khách). Khách chưa có thì trường là null.
     *
     * @return array<string, mixed>
     */
    private static function customerRecent(Customer $customer): array
    {
        $recent = [];

        if ($customer->relationLoaded('lastDebtSale')) {
            $sale = $customer->lastDebtSale;
            $recent['last_debt_sale'] = $sale === null ? null : [
                'id' => $sale->id,
                'code' => $sale->code,
                'created_at' => MarketTime::iso($sale->created_at),
                'debt_amount' => $sale->debt_amount,
            ];
        }

        if ($customer->relationLoaded('lastCollection')) {
            $collection = $customer->lastCollection;
            $recent['last_collection'] = $collection === null ? null : [
                'id' => $collection->id,
                'created_at' => MarketTime::iso($collection->created_at),
                'amount' => $collection->amount,
            ];
        }

        return $recent;
    }

    /** @return array<string, mixed> */
    public static function lot(Lot $lot): array
    {
        $age = MarketTime::ageDays($lot->received_at);

        return [
            'id' => $lot->id,
            'product_id' => $lot->product_id,
            'product_name' => $lot->product->name,
            'base_unit' => $lot->product->base_unit,
            'receipt_id' => $lot->receipt_id,
            'receipt_code' => $lot->relationLoaded('receipt') ? $lot->receipt?->code : null,
            // Nhà cung cấp hàng của lô, chỉ khi đã nạp sẵn `supplier` (hộp Chọn lô lúc bán, Tồn kho, chi tiết lô). Lô không
            // có nhà cung cấp (tồn đầu kỳ, dòng phiếu chưa ghi) thì null.
            'supplier_name' => $lot->relationLoaded('supplier') ? $lot->supplier?->name : null,
            'received_at' => MarketTime::iso($lot->received_at),
            'age_days' => $age,
            'is_aging' => $age > (int) config('market.aging_days', 2),
            'packaging' => [
                'id' => $lot->packaging_id,
                'label' => $lot->packaging_label,
                'unit_name' => $lot->unit_name,
                'base_qty' => Qty::num($lot->unit_base_qty),
            ],
            'received_qty' => Qty::num($lot->received_qty),
            'received_units' => Qty::num(Qty::toUnits($lot->received_qty, $lot->unit_base_qty)),
            // Tổng các lần thương lái điều chỉnh tồn, âm là giảm. Chi tiết lô có từng lần.
            'adjusted_qty' => Qty::num($lot->adjusted_qty),
            'remaining_qty' => Qty::num($lot->remaining_qty),
            'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
            'default_sale_price' => $lot->default_sale_price,
            // Quy cách đang bày bán khi phần còn lại đã phân hết sang quy cách khác; null là vẫn bán theo `packaging`.
            'sale_packaging' => self::lotPackaging($lot, $lot->salePackaging()),
            'bao_price' => $lot->bao_price,
            'bao_price_locked' => $lot->isBaoPriceLocked(),
        ];
    }

    /**
     * Quy cách riêng của lô kèm giá bán và số còn lại tính theo nó.
     *
     * @return array{id: int, label: string, unit_name: string, base_qty: int|float|null, sale_price: int|null, remaining_units: int|float|null}|null
     */
    public static function lotPackaging(Lot $lot, ?ProductPackaging $packaging): ?array
    {
        return $packaging === null ? null : [
            'id' => $packaging->id,
            'label' => $packaging->label,
            'unit_name' => $packaging->unit_name,
            'base_qty' => Qty::num($packaging->base_qty),
            'sale_price' => $packaging->sale_price,
            'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $packaging->base_qty)),
        ];
    }

    /**
     * Một lần phân lại hàng của lô.
     *
     * @return array<string, mixed>
     */
    public static function repack(LotRepack $repack): array
    {
        return [
            'id' => $repack->id,
            'created_at' => MarketTime::iso($repack->created_at),
            'before_qty' => Qty::num($repack->before_qty),
            'spoiled_qty' => Qty::num($repack->spoiled_qty),
            'after_qty' => Qty::num($repack->after_qty),
            'packaging_label' => $repack->packaging_label,
            'unit_name' => $repack->unit_name,
            'sale_price' => $repack->sale_price,
            'whole' => $repack->is_whole,
            'note' => $repack->note,
            'user' => $repack->user?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function saleLine(SaleLine $line): array
    {
        return [
            'id' => $line->id,
            'lot_id' => $line->lot_id,
            'lot_received_at' => $line->relationLoaded('lot') ? MarketTime::iso($line->lot?->received_at) : null,
            'lot_remaining_qty' => $line->relationLoaded('lot') ? Qty::num($line->lot?->remaining_qty) : null,
            'product_id' => $line->product_id,
            'product_name' => $line->product->name,
            // Nhà cung cấp hàng của lô đã bán, chỉ khi đã nạp sẵn `lot.supplier`.
            'supplier_name' => $line->relationLoaded('lot') && $line->lot?->relationLoaded('supplier') ? $line->lot->supplier?->name : null,
            'image_url' => ProductImage::urlFor($line->product),
            'packaging_id' => $line->packaging_id,
            'packaging_label' => $line->packaging_label,
            'unit_name' => $line->unit_name,
            'unit_base_qty' => Qty::num($line->unit_base_qty),
            'quantity' => Qty::num($line->quantity),
            'base_qty' => Qty::num($line->base_qty),
            'unit_price' => $line->unit_price,
            'amount' => $line->amount,
            'returned_quantity' => Qty::num($line->returned_quantity),
            'returned_amount' => $line->returned_amount,
            'returnable_quantity' => Qty::num($line->quantity - $line->returned_quantity),
        ];
    }

    /** @return array<string, mixed> */
    public static function sale(Sale $sale, bool $detail = false): array
    {
        $data = [
            'id' => $sale->id,
            'code' => $sale->code,
            'seq' => $sale->seq,
            'shift_id' => $sale->shift_id,
            'created_at' => MarketTime::iso($sale->created_at),
            'edited_at' => MarketTime::iso($sale->edited_at),
            // Tăng mỗi lần sửa. Gửi lại khi lưu sửa đơn để không ghi đè lần sửa ở máy khác.
            'revision' => $sale->revision,
            // Giờ máy tạo đơn lúc mất mạng (đơn gửi bù); null là gửi ngay lúc bán.
            'offline_at' => MarketTime::iso($sale->offline_at),
            // Ghi chú vựa nhập lúc tạo đơn.
            'note' => $sale->note,
            'seller' => $sale->seller === null ? null : ['id' => $sale->seller->id, 'name' => $sale->seller->name],
            'customer' => $sale->customer === null ? null : self::customer($sale->customer),
            'customer_label' => $sale->customer === null ? 'Khách lẻ' : $sale->customer->name,
            'lines_count' => $sale->relationLoaded('lines') ? $sale->lines->count() : (int) ($sale->lines_count ?? 0),
            'total_amount' => $sale->total_amount,
            'paid_amount' => $sale->paid_amount,
            'debt_amount' => $sale->debt_amount,
            'cash_given' => $sale->cash_given,
            'change_amount' => $sale->change_amount,
            'payment_status' => $sale->payment_status->value,
            'payment_status_label' => $sale->payment_status->label(),
            'payment_method' => $sale->payment_method->value,
            'payment_method_label' => $sale->payment_method->label(),
            'returned_amount' => $sale->returned_amount,
            // Trả lại món chưa chốt giá thì tiền trả là 0đ, nên xét cả số lần trả.
            'has_returns' => $sale->returned_amount > 0
                || ($sale->relationLoaded('returns') ? $sale->returns->isNotEmpty() : ($sale->returns_count ?? 0) > 0),
            // Số món chưa chốt giá (0đ). Lớn hơn 0 thì app và CRM làm nổi đơn này; phải nhập giá trước khi chốt ca.
            'unpriced_lines_count' => $sale->relationLoaded('lines')
                ? $sale->lines->filter(fn (SaleLine $l): bool => $l->isUnpriced())->count()
                : (int) ($sale->unpriced_lines_count ?? 0),
            // Số ảnh chứng minh thanh toán; ảnh nằm trong `proofs` của chi tiết đơn.
            'proofs_count' => $sale->relationLoaded('proofs') ? $sale->proofs->count() : (int) ($sale->proofs_count ?? 0),
        ];

        if ($detail) {
            $open = $sale->shift->isOpen();
            $data['can_edit'] = $open && ! $data['has_returns'];
            $data['can_return'] = $sale->lines->contains(fn (SaleLine $l): bool => $l->quantity > $l->returned_quantity);
            // Phần tiền khách đưa đã trừ vào nợ cũ (không tính vào paid_amount của đơn).
            $data['debt_payment_amount'] = (int) $sale->debtCollections()->whereNull('reversed_at')->sum('amount');
            $data['lines'] = $sale->lines->map(fn (SaleLine $l): array => self::saleLine($l))->all();
            $data['returns'] = $sale->returns->map(fn (SaleReturn $r): array => self::saleReturn($r))->all();
            // Tiền chuyển khoản ngân hàng báo về (đơn trả bằng chuyển khoản), null với đơn tiền mặt.
            $data['transfer'] = BankTransferService::forSale($sale);
            $data['proofs'] = $sale->proofs->map(fn (PaymentProof $p): array => self::paymentProof($p))->all();
        }

        return $data;
    }

    /**
     * Đơn còn món chưa chốt giá, gọn để liệt kê ở màn chốt ca.
     *
     * @return array<string, mixed>
     */
    public static function unpricedSale(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'code' => $sale->code,
            'created_at' => MarketTime::iso($sale->created_at),
            'customer_label' => $sale->customer === null ? 'Khách lẻ' : $sale->customer->name,
            'lines' => $sale->unpricedLines->map(fn (SaleLine $l): array => [
                'id' => $l->id,
                'product_name' => $l->product->name,
                'unit_name' => $l->unit_name,
                'quantity' => Qty::num($l->quantity),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function saleReturn(SaleReturn $return): array
    {
        return [
            'id' => $return->id,
            'sale_id' => $return->sale_id,
            'shift_id' => $return->shift_id,
            'created_at' => MarketTime::iso($return->created_at),
            'total_amount' => $return->total_amount,
            'debt_offset_amount' => $return->debt_offset_amount,
            'cash_refund_amount' => $return->cash_refund_amount,
            'debt_before' => $return->debt_before,
            'debt_after' => $return->debt_after,
            'note' => $return->note,
            'lines' => $return->relationLoaded('lines')
                ? $return->lines->map(fn ($l): array => [
                    'sale_line_id' => $l->sale_line_id,
                    'quantity' => Qty::num($l->quantity),
                    'amount' => $l->amount,
                ])->all()
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function collection(DebtCollection $collection, ?int $openShiftId = null): array
    {
        return [
            'id' => $collection->id,
            // Mã lần thu theo ca (TN-A1-111226-001), nội dung chuyển khoản khi khách trả bằng mã QR.
            'code' => $collection->code,
            'customer_id' => $collection->customer_id,
            'shift_id' => $collection->shift_id,
            'sale_id' => $collection->sale_id,
            'amount' => $collection->amount,
            'payment_method' => $collection->payment_method->value,
            'payment_method_label' => $collection->payment_method->label(),
            'note' => $collection->note,
            'collected_by' => $collection->relationLoaded('collector') ? $collection->collector?->name : null,
            'created_at' => MarketTime::iso($collection->created_at),
            'offline_at' => MarketTime::iso($collection->offline_at),
            'is_reversed' => $collection->isReversed(),
            'reversed_at' => MarketTime::iso($collection->reversed_at),
            'reversal_reason' => $collection->reversal_reason,
            // Thương lái thu trên CRM và giữ tiền: không thuộc ca nào, vựa không sửa, không đảo được.
            'by_wholesaler' => $collection->isByWholesaler(),
            'can_edit' => ! $collection->isReversed() && ! $collection->isByWholesaler() && $collection->sale_id === null && $collection->shift_id === $openShiftId,
            'can_reverse' => ! $collection->isReversed() && ! $collection->isByWholesaler(),
            // Ảnh chứng minh thanh toán, chỉ khi đã nạp sẵn `proofs`.
            'proofs' => $collection->relationLoaded('proofs')
                ? $collection->proofs->map(fn (PaymentProof $p): array => self::paymentProof($p))->all()
                : [],
        ];
    }

    /**
     * Ảnh chứng minh thanh toán của đơn hoặc lần thu nợ. Lệnh API của app nhận đường dẫn API (tải kèm token),
     * trang CRM nhận đường dẫn web. can_delete: vựa còn xóa được ảnh ở app; CRM chỉ xem.
     *
     * @return array{id: int, url: string, width: int|null, height: int|null, created_at: string|null, uploaded_by: string|null, can_delete: bool}
     */
    public static function paymentProof(PaymentProof $proof): array
    {
        $api = request()->routeIs('api.*');

        return [
            'id' => $proof->id,
            'url' => route($api ? 'api.v1.payment-proofs.show' : 'crm.payment-proofs.show', ['proof' => $proof->id]),
            'width' => $proof->width,
            'height' => $proof->height,
            'created_at' => MarketTime::iso($proof->created_at),
            'uploaded_by' => $proof->uploader?->name,
            'can_delete' => $api && $proof->canDelete(),
        ];
    }

    /** @return array<string, mixed> */
    public static function debtEntry(DebtEntry $entry, ?int $openShiftId = null): array
    {
        return [
            'id' => $entry->id,
            'type' => $entry->type->value,
            'label' => $entry->type->label(),
            'amount' => $entry->amount,
            'balance_after' => $entry->balance_after,
            'occurred_at' => MarketTime::iso($entry->occurred_at),
            'in_open_shift' => $entry->shift_id !== null && $entry->shift_id === $openShiftId,
            'note' => $entry->note,
            'user' => $entry->user?->name,
            'sale' => $entry->sale === null ? null : [
                'id' => $entry->sale->id,
                'code' => $entry->sale->code,
                'payment_status' => $entry->sale->payment_status->value,
                'payment_status_label' => $entry->sale->payment_status->label(),
                'offline_at' => MarketTime::iso($entry->sale->offline_at),
                'note' => $entry->sale->note,
            ],
            'collection' => $entry->collection === null ? null : self::collection($entry->collection, $openShiftId),
        ];
    }

    /** @return array<string, mixed> */
    public static function receipt(Receipt $receipt, bool $detail = false): array
    {
        $lots = $receipt->relationLoaded('lots') ? $receipt->lots : collect();
        $baoMissing = $lots->filter(fn (Lot $l): bool => $l->bao_price === null)->count();
        $lines = $receipt->relationLoaded('lines') ? $receipt->lines : collect();
        $short = $lines->filter(fn (ReceiptLine $l): bool => $l->received_qty !== null && $l->received_qty < $l->expected_qty);

        $state = match (true) {
            $receipt->status === ReceiptStatus::Waiting => 'needs_receive',
            $receipt->status === ReceiptStatus::Cancelled => 'cancelled',
            $receipt->status === ReceiptStatus::Completed => 'done',
            $baoMissing > 0 => 'needs_bao_price',
            default => 'done',
        };

        $data = [
            'id' => $receipt->id,
            'code' => $receipt->code,
            'status' => $receipt->status->value,
            'status_label' => $state === 'needs_bao_price' ? 'Cần về giá cho lái' : $receipt->status->label(),
            'app_state' => $state,
            'note' => $receipt->note,
            'receive_note' => $receipt->receive_note,
            'revision' => $receipt->revision,
            'sent_at' => MarketTime::iso($receipt->sent_at),
            'received_at' => MarketTime::iso($receipt->received_at),
            'bao_price_due_at' => MarketTime::iso($receipt->bao_price_due_at),
            'bao_price_overdue' => $baoMissing > 0 && $receipt->bao_price_due_at !== null && $receipt->bao_price_due_at->isPast(),
            'lines_count' => $lines->count(),
            'short_lines_count' => $short->count(),
            // Số dòng vựa báo nhận nhiều hơn phiếu, kể cả dòng thương lái đã xử lý xong phần dư.
            'over_lines_count' => $lines->filter(fn (ReceiptLine $l): bool => (int) $l->over_qty > 0)->count(),
            'bao_missing_count' => $baoMissing,
        ];

        if ($detail) {
            $byLine = $lots->keyBy('receipt_line_id');
            $data['lines'] = $lines->map(fn (ReceiptLine $l): array => self::receiptLine($l, $byLine->get($l->id)))->values()->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function receiptLine(ReceiptLine $line, ?Lot $lot = null): array
    {
        return [
            'id' => $line->id,
            'product_id' => $line->product_id,
            'product_name' => $line->product->name,
            // Nhà cung cấp của dòng, chỉ khi đã nạp sẵn `lines.supplier`; dòng chưa ghi nhà cung cấp thì null.
            'supplier_name' => $line->relationLoaded('supplier') ? $line->supplier?->name : null,
            'image_url' => ProductImage::urlFor($line->product),
            'base_unit' => $line->product->base_unit,
            'packaging' => [
                'id' => $line->packaging_id,
                'label' => $line->packaging_label,
                'unit_name' => $line->unit_name,
                'base_qty' => Qty::num($line->unit_base_qty),
            ],
            'expected_qty' => Qty::num($line->expected_qty),
            'received_qty' => Qty::num($line->received_qty),
            'short_qty' => $line->received_qty === null ? null : Qty::num(max($line->expected_qty - $line->received_qty, 0)),
            'short_base_qty' => $line->received_qty === null
                ? null
                : Qty::num(Qty::toBase(max($line->expected_qty - $line->received_qty, 0), $line->unit_base_qty)),
            // Phần nhận nhiều hơn phiếu: không nằm trong received_qty và chưa vào kho, chờ thương lái lập phiếu.
            'over_qty' => $line->received_qty === null ? null : Qty::num((int) $line->over_qty),
            'over_state' => match (true) {
                (int) $line->over_qty === 0 => null,
                $line->isOverPending() => 'pending',
                $line->over_receipt_id !== null => 'receipted',
                default => 'dismissed',
            },
            'default_sale_price' => $lot === null ? $line->default_sale_price : $lot->default_sale_price,
            // Ghi chú của thương lái cho riêng dòng này, nhập lúc tạo phiếu trên CRM.
            'note' => $line->note,
            // Ghi chú vựa gửi kèm lúc nhận, dòng nào cũng ghi được (thiếu, dư hay đủ). Lưu riêng, không đè lên ghi chú của thương lái.
            'stall_note' => $line->stall_note,
            'lot_id' => $lot?->id,
            'bao_price' => $lot?->bao_price,
            'bao_price_locked' => $lot?->isBaoPriceLocked() ?? false,
            'media' => $line->relationLoaded('media')
                ? $line->media->map(fn (ReceiptLineMedia $m): array => self::media($m))->all()
                : [],
        ];
    }

    /** @return array<string, mixed> */
    public static function media(ReceiptLineMedia $media): array
    {
        return [
            'id' => $media->id,
            'type' => $media->type,
            'mime' => $media->mime,
            'size' => $media->size,
            'original_name' => $media->original_name,
            'url' => route('api.v1.receipt-media.show', ['media' => $media->id]),
        ];
    }

    /** @return array<string, mixed> */
    public static function notification(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'kind' => $data['kind'] ?? 'general',
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'data' => $data['data'] ?? (object) [],
            'read_at' => MarketTime::iso($notification->read_at),
            'created_at' => MarketTime::iso($notification->created_at),
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array<string, int>
     */
    public static function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
