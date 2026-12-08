<?php

namespace App\Services;

use App\Enums\DebtEntryType;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\ProductPackaging;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
        private readonly DebtService $debts,
    ) {}

    /**
     * Tính thử đơn trước khi lưu: thành tiền từng dòng và cách chia tiền khách đưa.
     *
     * @param  array{customer_id?: int|null, cash_given?: int|null, lines: array<int, array<string, mixed>>}  $data
     * @return array<string, mixed>
     */
    public function quote(Stall $stall, array $data): array
    {
        $customer = isset($data['customer_id'])
            ? Customer::query()->where('stall_id', $stall->id)->whereKey($data['customer_id'])->first()
            : null;

        if (isset($data['customer_id']) && $customer === null) {
            throw DomainException::invalid('Không tìm thấy khách này ở sạp.', 'CUSTOMER_NOT_FOUND');
        }

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->whereIn('id', array_map('intval', array_column($data['lines'], 'lot_id')))
            ->with('product')
            ->get()
            ->keyBy('id');

        $lines = $this->prepareLines($data['lines'], $lots, checkStock: true);
        $total = array_sum(array_column($lines, 'amount'));
        $cash = (int) ($data['cash_given'] ?? ($customer === null ? $total : 0));
        $pay = PaymentCalculator::checkout($total, $cash, $customer?->debt_balance);

        return [
            'lines' => $lines,
            'total_amount' => $total,
            'cash_given' => $cash,
            'payment' => $pay,
            'customer' => $customer,
            'debt_before' => $customer?->debt_balance,
            'debt_after' => $customer === null ? null : $customer->debt_balance + $pay['debt'] - $pay['debt_payment'],
        ];
    }

    /**
     * Lưu đơn bán: trừ tồn đúng lô đã chọn, ghi nợ nếu khách sỉ chưa trả đủ.
     *
     * @param  array{customer_id?: int|null, cash_given: int, lines: array<int, array<string, mixed>>}  $data
     */
    public function create(Stall $stall, User $user, array $data): Sale
    {
        return DB::transaction(function () use ($stall, $user, $data) {
            $shift = $this->shifts->current($stall, lock: true);
            $customer = isset($data['customer_id']) ? $this->debts->lockCustomer($stall, (int) $data['customer_id']) : null;

            if ($customer !== null && ! $customer->is_active) {
                throw DomainException::invalid('Khách này đã ngừng, không bán ghi tên được.', 'CUSTOMER_INACTIVE');
            }

            $lots = $this->stock->lockLots($stall, array_column($data['lines'], 'lot_id'));
            $lines = $this->prepareLines($data['lines'], $lots, checkStock: false);
            $total = array_sum(array_column($lines, 'amount'));
            $debtBefore = $customer?->debt_balance;
            $pay = PaymentCalculator::checkout($total, (int) $data['cash_given'], $debtBefore);

            $shift->order_seq++;
            $shift->save();

            $sale = Sale::create([
                'code' => $this->code($stall, $shift, $shift->order_seq),
                'stall_id' => $stall->id,
                'shift_id' => $shift->id,
                'seq' => $shift->order_seq,
                'customer_id' => $customer?->id,
                'seller_id' => $user->id,
                'total_amount' => $total,
                'paid_amount' => $pay['paid'],
                'debt_amount' => $pay['debt'],
                'cash_given' => (int) $data['cash_given'],
                'change_amount' => $pay['change'],
                'payment_status' => $pay['status'],
            ]);

            foreach ($lines as $index => $line) {
                /** @var Lot $lot */
                $lot = $lots->get($line['lot_id']);

                SaleLine::create([
                    'sale_id' => $sale->id,
                    'lot_id' => $lot->id,
                    'product_id' => $lot->product_id,
                    'packaging_id' => $line['packaging_id'],
                    'packaging_label' => $line['packaging_label'],
                    'unit_name' => $line['unit_name'],
                    'unit_base_qty' => $line['unit_base_qty'],
                    'quantity' => $line['quantity'],
                    'base_qty' => $line['base_qty'],
                    'unit_price' => $line['unit_price'],
                    'amount' => $line['amount'],
                    'sort_order' => $index,
                ]);

                $this->stock->adjust($lot, -$line['base_qty'], StockMovementType::Sale, $shift, $user, $sale);
            }

            if ($customer !== null && $pay['debt'] > 0) {
                $this->debts->post($customer, DebtEntryType::Sale, $pay['debt'], $shift, $user, ['sale_id' => $sale->id], null, $sale->created_at);
            }

            if ($customer !== null && $pay['debt_payment'] > 0) {
                $this->debts->recordCollection($customer, $pay['debt_payment'], $shift, $user, $sale, 'Tiền dư khi thanh toán '.$sale->code);
            }

            Activity::log($stall->id, $user, 'sale.created', $sale, [
                'code' => $sale->code,
                'total_amount' => $total,
                'paid_amount' => $pay['paid'],
                'debt_amount' => $pay['debt'],
                'debt_payment' => $pay['debt_payment'],
                'debt_before' => $debtBefore,
                'debt_after' => $customer?->debt_balance,
            ]);

            return $sale;
        });
    }

    /**
     * Sửa đơn khi ca còn mở và đơn chưa có trả hàng. Sửa trên đúng lô đã bán:
     * đổi số lượng, giá hoặc bỏ bớt dòng; không đổi khách, không xóa hết dòng.
     *
     * @param  array{lines: array<int, array{id: int, quantity: int|float|string, unit_price?: int|null}>, extra_cash?: int|null}  $data
     * @return array{sale: Sale, cash_refund: int, change: int, debt_change: int}
     */
    public function update(Stall $stall, User $user, int $saleId, array $data): array
    {
        return DB::transaction(function () use ($stall, $user, $saleId, $data) {
            $shift = $this->shifts->current($stall, lock: true);

            $sale = Sale::query()->where('stall_id', $stall->id)->whereKey($saleId)->lockForUpdate()->first();

            if ($sale === null) {
                throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
            }

            if ($sale->shift_id !== $shift->id) {
                throw DomainException::conflict('Ca của đơn này đã chốt nên không sửa được. Bán nhầm thì ghi khách trả hàng.', 'SALE_SHIFT_CLOSED');
            }

            if ($sale->hasReturns()) {
                throw DomainException::conflict('Đơn đã có trả hàng nên không sửa được.', 'SALE_HAS_RETURNS');
            }

            $customer = $sale->customer_id === null ? null : $this->debts->lockCustomer($stall, $sale->customer_id);

            /** @var Collection<int, SaleLine> $existing */
            $existing = $sale->lines()->get()->keyBy('id');
            $input = collect($data['lines'])->keyBy(fn (array $line): int => (int) $line['id']);

            if ($input->keys()->diff($existing->keys())->isNotEmpty()) {
                throw DomainException::invalid('Có dòng không thuộc đơn này. Sửa đơn không thêm được sản phẩm mới.', 'SALE_LINE_NOT_FOUND');
            }

            $lots = $this->stock->lockLots($stall, $existing->pluck('lot_id')->all());
            $before = ['total_amount' => $sale->total_amount, 'paid_amount' => $sale->paid_amount, 'debt_amount' => $sale->debt_amount];
            $newTotal = 0;
            $kept = 0;

            foreach ($existing as $line) {
                /** @var Lot $lot */
                $lot = $lots->get($line->lot_id);
                $in = $input->get($line->id);
                $qty = $in === null ? 0 : Qty::milli($in['quantity']);

                if ($qty <= 0) {
                    $this->stock->adjust($lot, $line->base_qty, StockMovementType::SaleEdit, $shift, $user, $sale, 'Bỏ dòng khi sửa đơn');
                    $line->delete();

                    continue;
                }

                $price = isset($in['unit_price']) ? (int) $in['unit_price'] : $line->unit_price;
                $base = Qty::toBase($qty, $line->unit_base_qty);

                $this->stock->adjust($lot, $line->base_qty - $base, StockMovementType::SaleEdit, $shift, $user, $sale, 'Sửa đơn');

                $line->forceFill([
                    'quantity' => $qty,
                    'base_qty' => $base,
                    'unit_price' => $price,
                    'amount' => Qty::amount($qty, $price),
                ])->save();

                $newTotal += $line->amount;
                $kept++;
            }

            if ($kept === 0) {
                throw DomainException::invalid('Không xóa hết dòng của đơn được. Muốn bỏ cả đơn thì ghi khách trả hàng.', 'SALE_NEEDS_LINE');
            }

            $extra = (int) ($data['extra_cash'] ?? 0);
            $oldTotal = $sale->total_amount;
            $oldDebt = $sale->debt_amount;
            $paid = $sale->paid_amount;
            $refund = 0;
            $change = 0;

            if ($customer === null) {
                // Khách lẻ luôn trả đủ: tăng thì thu thêm, giảm thì trả lại tiền.
                if ($newTotal > $oldTotal) {
                    $need = $newTotal - $oldTotal;

                    if ($extra < $need) {
                        throw DomainException::invalid(
                            'Khách lẻ phải trả đủ phần tăng thêm của đơn.',
                            'RETAIL_MUST_PAY_FULL',
                            ['missing_amount' => $need - $extra],
                        );
                    }

                    $change = $extra - $need;
                } else {
                    $refund = $oldTotal - $newTotal;
                    $change = $extra;
                }

                $paid = $newTotal;
            } else {
                // Khách sỉ: phần giảm trừ vào nợ của đơn trước, hết nợ mới trả lại tiền.
                if ($newTotal < $oldTotal) {
                    $delta = $oldTotal - $newTotal;
                    $refund = $delta - min($oldDebt, $delta);
                    $paid -= $refund;
                }

                $outstanding = $newTotal - $paid;

                if ($extra > $outstanding) {
                    throw DomainException::invalid(
                        'Tiền khách đưa thêm nhiều hơn phần còn thiếu của đơn. Phần trả nợ cũ hãy ghi ở Thu nợ.',
                        'EXTRA_CASH_TOO_MUCH',
                        ['max_amount' => $outstanding],
                    );
                }

                $paid += $extra;
            }

            $newDebt = $newTotal - $paid;

            $sale->forceFill([
                'total_amount' => $newTotal,
                'paid_amount' => $paid,
                'debt_amount' => $newDebt,
                'cash_given' => $sale->cash_given + $extra,
                'change_amount' => $change,
                'payment_status' => PaymentStatus::for($newTotal, $paid),
                'edited_at' => now(),
            ])->save();

            if ($customer !== null && $newDebt !== $oldDebt) {
                $this->syncSaleDebt($sale, $customer, $shift, $user);
            }

            Activity::log($stall->id, $user, 'sale.updated', $sale, [
                'code' => $sale->code,
                'before' => $before,
                'after' => ['total_amount' => $newTotal, 'paid_amount' => $paid, 'debt_amount' => $newDebt],
                'extra_cash' => $extra,
                'cash_refund' => $refund,
            ]);

            return ['sale' => $sale, 'cash_refund' => $refund, 'change' => $change, 'debt_change' => $newDebt - $oldDebt];
        });
    }

    /**
     * Đưa dòng "Đơn ghi nợ" của đơn về đúng số nợ mới rồi tính lại số dư các dòng sau.
     */
    private function syncSaleDebt(Sale $sale, Customer $customer, Shift $shift, User $user): void
    {
        $entry = DebtEntry::query()
            ->where('sale_id', $sale->id)
            ->where('type', DebtEntryType::Sale)
            ->first();

        if ($entry === null && $sale->debt_amount > 0) {
            DebtEntry::create([
                'stall_id' => $sale->stall_id,
                'customer_id' => $customer->id,
                'shift_id' => $shift->id,
                'type' => DebtEntryType::Sale,
                'amount' => $sale->debt_amount,
                'balance_after' => 0,
                'sale_id' => $sale->id,
                'user_id' => $user->id,
                'occurred_at' => $sale->created_at,
            ]);
        } elseif ($entry !== null && $sale->debt_amount === 0) {
            $entry->delete();
        } elseif ($entry !== null) {
            $entry->amount = $sale->debt_amount;
            $entry->save();
        }

        $this->debts->resync($customer);
    }

    /**
     * Kiểm và quy đổi các dòng của đơn theo lô và quy cách bán.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  Collection<int, Lot>  $lots
     * @return array<int, array{lot_id: int, product_id: int, product_name: string, packaging_id: int|null, packaging_label: string, unit_name: string, unit_base_qty: int, quantity: int, base_qty: int, unit_price: int, amount: int}>
     */
    private function prepareLines(array $lines, Collection $lots, bool $checkStock): array
    {
        $packagings = ProductPackaging::query()
            ->whereIn('id', array_filter(array_map(fn (array $l): ?int => isset($l['packaging_id']) ? (int) $l['packaging_id'] : null, $lines)))
            ->get()
            ->keyBy('id');

        $prepared = [];
        /** @var array<int, int> $needed */
        $needed = [];

        foreach ($lines as $line) {
            $lot = $lots->get((int) $line['lot_id']);

            if ($lot === null) {
                throw DomainException::invalid('Có lô không thuộc sạp này hoặc không còn tồn tại.', 'LOT_NOT_FOUND', ['lot_id' => (int) $line['lot_id']]);
            }

            $label = $lot->packaging_label;
            $unitName = $lot->unit_name;
            $unitBase = $lot->unit_base_qty;
            $packagingId = $lot->packaging_id;

            if (isset($line['packaging_id']) && (int) $line['packaging_id'] !== $lot->packaging_id) {
                $packaging = $packagings->get((int) $line['packaging_id']);

                if ($packaging === null || $packaging->product_id !== $lot->product_id || ! $packaging->is_active) {
                    throw DomainException::invalid('Quy cách bán không hợp với sản phẩm của lô.', 'PACKAGING_INVALID', ['lot_id' => $lot->id]);
                }

                $label = $packaging->label;
                $unitName = $packaging->unit_name;
                $unitBase = $packaging->base_qty;
                $packagingId = $packaging->id;
            }

            $qty = Qty::milli($line['quantity']);
            $base = Qty::toBase($qty, $unitBase);

            if ($qty <= 0 || $base <= 0) {
                throw DomainException::invalid('Số lượng phải lớn hơn 0.', 'QUANTITY_INVALID', ['lot_id' => $lot->id]);
            }

            $needed[$lot->id] = ($needed[$lot->id] ?? 0) + $base;

            if ($checkStock && $needed[$lot->id] > $lot->remaining_qty) {
                throw DomainException::conflict(
                    sprintf('%s không đủ hàng trong lô đã chọn.', $lot->product->name),
                    'LOT_INSUFFICIENT',
                    ['lot_id' => $lot->id, 'remaining_qty' => Qty::num($lot->remaining_qty)],
                );
            }

            $price = (int) $line['unit_price'];

            $prepared[] = [
                'lot_id' => $lot->id,
                'product_id' => $lot->product_id,
                'product_name' => $lot->product->name,
                'packaging_id' => $packagingId,
                'packaging_label' => $label,
                'unit_name' => $unitName,
                'unit_base_qty' => $unitBase,
                'quantity' => $qty,
                'base_qty' => $base,
                'unit_price' => $price,
                'amount' => Qty::amount($qty, $price),
            ];
        }

        return $prepared;
    }

    private function code(Stall $stall, Shift $shift, int $seq): string
    {
        return sprintf('DB-%s-%s-%03d', $stall->code, $shift->work_date->format('dmy'), $seq);
    }
}
