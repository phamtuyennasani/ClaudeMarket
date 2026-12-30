<?php

namespace App\Services;

use App\Enums\DebtEntryType;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Stall;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Khách trả hàng. Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở.
 *
 * Xử lý tiền: đơn trả một phần hoặc ghi nợ thì trừ vào nợ của khách trước, phần
 * còn lại trả tiền mặt; đơn đã trả đủ bằng tiền thì trả lại tiền, nợ để nguyên.
 */
class ReturnService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
        private readonly DebtService $debts,
    ) {}

    /**
     * @param  array<int, array{sale_line_id: int, quantity: int|float|string}>  $lines
     * @return array{lines: array<int, array{line: SaleLine, quantity: int, base_qty: int, amount: int}>, total_amount: int, debt_offset_amount: int, cash_refund_amount: int, debt_before: int|null, debt_after: int|null}
     */
    public function quote(Sale $sale, array $lines): array
    {
        $sale->loadMissing('lines.product', 'customer');

        return $this->compute($sale, $sale->lines, $lines, $sale->customer?->debt_balance);
    }

    /**
     * $expectedRefund là tiền mặt vựa đã trả lại khách theo tính toán trên máy (trả hàng lúc mất
     * mạng). Máy chủ tính ra số khác (máy khác vừa trả một phần đơn, nợ của khách đã đổi) thì
     * không lưu, để vựa xem lại trước khi ghi.
     *
     * Thương lái ghi trả hàng trên CRM thì hàng và tiền vẫn vào vựa như khi vựa tự ghi (lô cũ, ca đang mở),
     * và vựa nhận thông báo.
     *
     * @param  array<int, array{sale_line_id: int, quantity: int|float|string}>  $lines
     */
    public function create(Stall $stall, User $user, int $saleId, array $lines, ?string $note = null, ?int $expectedRefund = null): SaleReturn
    {
        $return = DB::transaction(function () use ($stall, $user, $saleId, $lines, $note, $expectedRefund) {
            $shift = $this->shifts->current($stall, lock: true);

            $sale = Sale::query()->where('stall_id', $stall->id)->whereKey($saleId)->lockForUpdate()->first();

            if ($sale === null) {
                throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
            }

            $customer = $sale->customer_id === null ? null : $this->debts->lockCustomer($stall, $sale->customer_id);
            $saleLines = $sale->lines()->with('product')->lockForUpdate()->get();
            $result = $this->compute($sale, $saleLines, $lines, $customer?->debt_balance);

            if ($expectedRefund !== null && $expectedRefund !== $result['cash_refund_amount']) {
                throw DomainException::conflict(
                    sprintf(
                        $user->usesCrm()
                            ? 'Đơn hoặc nợ của khách vừa đổi: tiền trả lại khách giờ là %sđ, không phải %sđ. Xem lại rồi ghi lần nữa.'
                            : 'Máy chủ tính tiền trả lại khách là %sđ, khác %sđ đã trả lúc mất mạng. Xem lại đơn rồi ghi lại lần trả này.',
                        number_format($result['cash_refund_amount'], 0, ',', '.'),
                        number_format($expectedRefund, 0, ',', '.'),
                    ),
                    'REFUND_AMOUNT_DIFFERS',
                    [
                        'cash_refund_amount' => $result['cash_refund_amount'],
                        'debt_offset_amount' => $result['debt_offset_amount'],
                        'expected_refund' => $expectedRefund,
                    ],
                );
            }

            $lots = $this->stock->lockLots($stall, array_map(fn (array $r): int => $r['line']->lot_id, $result['lines']));

            $return = SaleReturn::create([
                'sale_id' => $sale->id,
                'stall_id' => $stall->id,
                'shift_id' => $shift->id,
                'customer_id' => $customer?->id,
                'user_id' => $user->id,
                'total_amount' => $result['total_amount'],
                'debt_offset_amount' => $result['debt_offset_amount'],
                'cash_refund_amount' => $result['cash_refund_amount'],
                'debt_before' => $result['debt_before'],
                'debt_after' => $result['debt_after'],
                'note' => $note,
            ]);

            foreach ($result['lines'] as $row) {
                $line = $row['line'];
                /** @var Lot $lot */
                $lot = $lots->get($line->lot_id);

                SaleReturnLine::create([
                    'sale_return_id' => $return->id,
                    'sale_line_id' => $line->id,
                    'lot_id' => $line->lot_id,
                    'quantity' => $row['quantity'],
                    'base_qty' => $row['base_qty'],
                    'amount' => $row['amount'],
                ]);

                $line->forceFill([
                    'returned_quantity' => $line->returned_quantity + $row['quantity'],
                    'returned_base_qty' => $line->returned_base_qty + $row['base_qty'],
                    'returned_amount' => $line->returned_amount + $row['amount'],
                ])->save();

                $this->stock->adjust($lot, $row['base_qty'], StockMovementType::SaleReturn, $shift, $user, $return, 'Khách trả hàng '.$sale->code);
            }

            $sale->returned_amount += $result['total_amount'];
            $sale->save();

            if ($customer !== null && $result['debt_offset_amount'] > 0) {
                $this->debts->post($customer, DebtEntryType::SaleReturn, -$result['debt_offset_amount'], $shift, $user, [
                    'sale_id' => $sale->id,
                    'sale_return_id' => $return->id,
                ], 'Trả hàng đơn '.$sale->code);
            }

            Activity::log($stall->id, $user, 'sale.returned', $return, [
                'sale_code' => $sale->code,
                'total_amount' => $result['total_amount'],
                'debt_offset_amount' => $result['debt_offset_amount'],
                'cash_refund_amount' => $result['cash_refund_amount'],
                'note' => $note,
            ], $sale->code);

            return $return;
        });

        if ($user->usesCrm()) {
            $this->notifyStall($stall, $return);
        }

        return $return;
    }

    /** Báo vựa biết thương lái vừa ghi khách trả hàng: hàng nào về kho, tiền trả lại khách trừ vào ca nào. */
    private function notifyStall(Stall $stall, SaleReturn $return): void
    {
        $return->loadMissing('lines.saleLine.product', 'sale.customer', 'shift');
        $money = fn (int $amount): string => number_format($amount, 0, ',', '.').'đ';
        $items = $return->lines->take(3)->map(fn (SaleReturnLine $l): string => trim(sprintf(
            '%s %s %s', str_replace('.', ',', (string) Qty::num($l->quantity)), $l->saleLine->unit_name ?? '', $l->saleLine?->product->name ?? '',
        )))->implode(', ');
        $more = $return->lines->count() - 3;

        $parts = array_filter([
            $items.($more > 0 ? sprintf(' và %d món khác', $more) : '').', nhập lại kho',
            $return->debt_offset_amount > 0 ? 'Trừ nợ của khách '.$money($return->debt_offset_amount) : null,
            $return->cash_refund_amount > 0
                ? sprintf('Trả lại khách %s tiền mặt, trừ vào tiền của %s', $money($return->cash_refund_amount), lcfirst($return->shift->label()))
                : null,
            $return->note === null || trim($return->note) === '' ? null : 'Lý do: '.rtrim(trim($return->note), '.'),
        ]);

        Notifier::stall($stall->id, 'sale.returned', 'Thương lái ghi khách trả hàng '.($return->sale->code ?? ''), sprintf(
            '%s: %s.', $return->sale->customer->name ?? 'Khách lẻ', implode('. ', $parts),
        ), ['sale_id' => $return->sale_id]);
    }

    /**
     * @param  Collection<int, SaleLine>  $saleLines
     * @param  array<int, array{sale_line_id: int, quantity: int|float|string}>  $lines
     * @return array{lines: array<int, array{line: SaleLine, quantity: int, base_qty: int, amount: int}>, total_amount: int, debt_offset_amount: int, cash_refund_amount: int, debt_before: int|null, debt_after: int|null}
     */
    private function compute(Sale $sale, Collection $saleLines, array $lines, ?int $customerDebt): array
    {
        $byId = $saleLines->keyBy('id');
        $rows = [];
        $total = 0;

        foreach ($lines as $input) {
            $qty = Qty::milli($input['quantity']);

            if ($qty <= 0) {
                continue;
            }

            $line = $byId->get((int) $input['sale_line_id']);

            if ($line === null) {
                throw DomainException::invalid('Có dòng không thuộc đơn này.', 'SALE_LINE_NOT_FOUND');
            }

            $left = $line->quantity - $line->returned_quantity;

            if ($qty > $left) {
                throw DomainException::invalid(
                    sprintf('%s: chỉ còn trả được %s %s.', $line->lot?->productLabel() ?? $line->product->name, Qty::num($left), $line->unit_name),
                    'RETURN_EXCEEDS_SOLD',
                    ['sale_line_id' => $line->id, 'max_quantity' => Qty::num($left)],
                );
            }

            // Trả nốt phần còn lại thì lấy đúng số tiền còn lại để không lệch đồng lẻ.
            $amount = $qty === $left ? $line->amount - $line->returned_amount : Qty::amount($qty, $line->unit_price);
            $base = $qty === $left ? $line->base_qty - $line->returned_base_qty : Qty::toBase($qty, $line->unit_base_qty);

            $rows[] = ['line' => $line, 'quantity' => $qty, 'base_qty' => $base, 'amount' => $amount];
            $total += $amount;
        }

        if ($rows === []) {
            throw DomainException::invalid('Chưa nhập số lượng trả ở dòng nào.', 'RETURN_EMPTY');
        }

        // Đơn có trả hàng thì không sửa được nữa, nên món chưa chốt giá mà khách còn giữ sẽ không nhập giá được
        // và vựa không chốt ca được. Khách trả lại hết món đó thì không cần giá.
        $returning = [];
        foreach ($rows as $row) {
            $returning[$row['line']->id] = $row['quantity'];
        }

        foreach ($saleLines as $line) {
            if ($line->isUnpriced() && $line->returned_quantity + ($returning[$line->id] ?? 0) < $line->quantity) {
                throw DomainException::conflict(
                    sprintf('%s chưa chốt giá. Sửa đơn để nhập giá trước rồi mới ghi trả hàng, hoặc ghi trả hết món này.', $line->product->name),
                    'SALE_UNPRICED',
                    ['sale_line_id' => $line->id],
                );
            }
        }

        $offset = 0;

        if ($customerDebt !== null && $sale->debt_amount > 0) {
            $offset = min($total, max($customerDebt, 0));
        }

        return [
            'lines' => $rows,
            'total_amount' => $total,
            'debt_offset_amount' => $offset,
            'cash_refund_amount' => $total - $offset,
            'debt_before' => $customerDebt,
            'debt_after' => $customerDebt === null ? null : $customerDebt - $offset,
        ];
    }
}
