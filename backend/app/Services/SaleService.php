<?php

namespace App\Services;

use App\Enums\DebtEntryType;
use App\Enums\PaymentMethod;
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
use App\Support\MarketTime;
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
     * @param  array{customer_id?: int|null, cash_given?: int|null, payment_method?: string|null, lines: array<int, array<string, mixed>>}  $data
     * @return array<string, mixed>
     */
    public function quote(Stall $stall, array $data): array
    {
        $customer = isset($data['customer_id'])
            ? Customer::query()->where('stall_id', $stall->id)->whereKey($data['customer_id'])->first()
            : null;

        if (isset($data['customer_id']) && $customer === null) {
            throw DomainException::invalid('Không tìm thấy khách này ở vựa.', 'CUSTOMER_NOT_FOUND');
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
        $method = self::method($data);
        $pay = PaymentCalculator::checkout($total, $cash, $customer?->debt_balance);
        self::assertNoTransferChange($method, $pay, $cash);

        return [
            'lines' => $lines,
            'total_amount' => $total,
            'cash_given' => $cash,
            'payment_method' => $method,
            'payment' => $pay,
            'customer' => $customer,
            'debt_before' => $customer?->debt_balance,
            'debt_after' => $customer === null ? null : $customer->debt_balance + $pay['debt'] - $pay['debt_payment'],
        ];
    }

    /**
     * Lưu đơn bán: trừ tồn đúng lô đã chọn, ghi nợ nếu khách sỉ chưa trả đủ.
     *
     * @param  array{customer_id?: int|null, cash_given: int, payment_method?: string|null, offline_at?: string|null, expected_change?: int|null, note?: string|null, lines: array<int, array<string, mixed>>}  $data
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
            $method = self::method($data);
            $pay = PaymentCalculator::checkout($total, (int) $data['cash_given'], $debtBefore);
            self::assertNoTransferChange($method, $pay, (int) $data['cash_given']);
            self::assertExpectedChange($data, $pay, $debtBefore);
            $offlineAt = MarketTime::fromClient($data['offline_at'] ?? null);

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
                'payment_method' => $method,
                'offline_at' => $offlineAt,
                'note' => $data['note'] ?? null,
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
                $this->debts->recordCollection($customer, $pay['debt_payment'], $shift, $user, $sale, 'Tiền dư khi thanh toán '.$sale->code, offlineAt: $offlineAt);
            }

            Activity::log($stall->id, $user, 'sale.created', $sale, [
                'code' => $sale->code,
                'total_amount' => $total,
                'paid_amount' => $pay['paid'],
                'debt_amount' => $pay['debt'],
                'debt_payment' => $pay['debt_payment'],
                'payment_method' => $method->value,
                'debt_before' => $debtBefore,
                'debt_after' => $customer?->debt_balance,
                'offline_at' => MarketTime::iso($offlineAt),
            ], $sale->code);

            return $sale;
        });
    }

    /**
     * Sửa đơn khi ca còn mở và đơn chưa có trả hàng: đổi số lượng, đổi giá, bỏ dòng, thêm dòng.
     * Dòng có sẵn sửa trên đúng lô đã bán; dòng mới chọn lô và cách bán như lúc tạo đơn.
     * Không đổi khách, không xóa hết dòng.
     *
     * Tiền khi tổng đơn giảm xử lý như một lần trả hàng: đơn có ghi nợ thì cấn vào tổng nợ
     * của khách trước, khách hết nợ mới trả lại tiền; đơn trả đủ thì trả lại tiền, nợ khác để nguyên.
     *
     * Khách sỉ mà lúc bán bấm nhầm tiền đã trả thì gửi `paid_amount` (và `payment_method`): đơn về đúng
     * số đó, phần thiếu ghi nợ, không tính là trả lại tiền. Xem {@see self::correctPayment()}.
     *
     * `revision` là bản của đơn người sửa đang thấy: đơn đã được sửa ở nơi khác thì không lưu, để không ghi đè.
     * Thương lái sửa trên CRM thì tiền vẫn tính vào ca đang mở của vựa, và vựa nhận thông báo kèm `reason`.
     *
     * @param  array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, paid_amount?: int|null, payment_method?: string|null, revision?: int|null, reason?: string|null}  $data
     * @return array{sale: Sale, cash_refund: int, change: int, debt_offset: int, debt_change: int, collected: int, line_changes: list<array{product_name: string, packaging_label: string, unit_name: string, quantity_before: int|float|null, quantity_after: int|float|null, price_before: int|null, price_after: int|null}>, total_before: int}
     */
    public function update(Stall $stall, User $user, int $saleId, array $data): array
    {
        $result = $this->saveUpdate($stall, $user, $saleId, $data);

        // Báo sau khi đã lưu xong, và không báo khi chỉ tính thử ({@see self::quoteUpdate()}).
        if ($user->usesCrm()) {
            $this->notifyStall($stall, $result, $data['reason'] ?? null);
        }

        return $result;
    }

    /**
     * @param  array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, paid_amount?: int|null, payment_method?: string|null, revision?: int|null, reason?: string|null}  $data
     * @return array{sale: Sale, cash_refund: int, change: int, debt_offset: int, debt_change: int, collected: int, line_changes: list<array{product_name: string, packaging_label: string, unit_name: string, quantity_before: int|float|null, quantity_after: int|float|null, price_before: int|null, price_after: int|null}>, total_before: int}
     */
    private function saveUpdate(Stall $stall, User $user, int $saleId, array $data): array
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

            if (isset($data['revision']) && (int) $data['revision'] !== $sale->revision) {
                throw DomainException::conflict(
                    'Đơn vừa được sửa ở nơi khác. Tải lại đơn rồi sửa trên số mới.',
                    'SALE_CHANGED',
                    ['revision' => $sale->revision],
                );
            }

            $customer = $sale->customer_id === null ? null : $this->debts->lockCustomer($stall, $sale->customer_id);

            /** @var Collection<int, SaleLine> $existing */
            $existing = $sale->lines()->get()->keyBy('id');

            // Dòng có `id` là dòng đang có của đơn; dòng không có `id` là dòng thêm mới.
            /** @var array<int, array<string, mixed>> $edits */
            $edits = [];
            /** @var array<int, array<string, mixed>> $adds */
            $adds = [];
            foreach ($data['lines'] as $line) {
                if (isset($line['id'])) {
                    $edits[(int) $line['id']] = $line;
                } else {
                    $adds[] = $line;
                }
            }

            if (array_diff(array_keys($edits), $existing->keys()->all()) !== []) {
                throw DomainException::invalid('Có dòng không thuộc đơn này.', 'SALE_LINE_NOT_FOUND');
            }

            $lots = $this->stock->lockLots($stall, [...$existing->pluck('lot_id')->all(), ...array_column($adds, 'lot_id')]);
            $added = $adds === [] ? [] : $this->prepareLines($adds, $lots, checkStock: false);
            $before = self::amounts($sale);
            $newTotal = 0;
            $kept = 0;
            $removed = 0;
            $changes = [];

            foreach ($existing as $line) {
                /** @var Lot $lot */
                $lot = $lots->get($line->lot_id);
                $in = $edits[$line->id] ?? null;
                $qty = $in === null ? 0 : Qty::milli($in['quantity']);

                if ($qty <= 0) {
                    $this->stock->adjust($lot, $line->base_qty, StockMovementType::SaleEdit, $shift, $user, $sale, 'Bỏ dòng khi sửa đơn');
                    $line->delete();
                    $removed++;
                    $changes[] = self::lineChange($lot, $line->packaging_label, $line->unit_name, $line->quantity, null, $line->unit_price, null);

                    continue;
                }

                $price = isset($in['unit_price']) ? (int) $in['unit_price'] : $line->unit_price;
                $base = Qty::toBase($qty, $line->unit_base_qty);

                $this->stock->adjust($lot, $line->base_qty - $base, StockMovementType::SaleEdit, $shift, $user, $sale, 'Sửa đơn');

                if ($qty !== $line->quantity || $price !== $line->unit_price) {
                    $changes[] = self::lineChange($lot, $line->packaging_label, $line->unit_name, $line->quantity, $qty, $line->unit_price, $price);
                }

                $line->forceFill([
                    'quantity' => $qty,
                    'base_qty' => $base,
                    'unit_price' => $price,
                    'amount' => Qty::amount($qty, $price),
                ])->save();

                $newTotal += $line->amount;
                $kept++;
            }

            // Dòng mới lấy hàng sau khi các dòng cũ đã trả phần giảm về lô.
            $sort = (int) $existing->max('sort_order');
            foreach ($added as $line) {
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
                    'sort_order' => ++$sort,
                ]);

                $this->stock->adjust($lot, -$line['base_qty'], StockMovementType::SaleEdit, $shift, $user, $sale, 'Thêm dòng khi sửa đơn');
                $changes[] = self::lineChange($lot, $line['packaging_label'], $line['unit_name'], null, $line['quantity'], null, $line['unit_price']);

                $newTotal += $line['amount'];
                $kept++;
            }

            if ($kept === 0) {
                throw DomainException::invalid('Không xóa hết dòng của đơn được. Muốn bỏ cả đơn thì ghi khách trả hàng.', 'SALE_NEEDS_LINE');
            }

            $extra = (int) ($data['extra_cash'] ?? 0);
            $oldTotal = $sale->total_amount;
            $oldDebt = $sale->debt_amount;
            $paid = $sale->paid_amount;
            $debtBefore = $customer?->debt_balance;
            $refund = 0;
            $change = 0;
            $offset = 0;
            $surplus = 0;
            $cashGiven = $sale->cash_given + $extra;
            $cashRefunded = $sale->cash_refund_amount;
            $oldMethod = $sale->payment_method;
            $corrected = isset($data['paid_amount']);

            if ($corrected) {
                $paid = (int) $data['paid_amount'];
                $cashGiven = $this->correctPayment($sale, $newTotal, $paid, PaymentMethod::tryFrom((string) ($data['payment_method'] ?? '')) ?? $sale->payment_method);

                // Ghi lại số đã trả hay hình thức trả là số cuối cùng của đơn: phần đã trả lại trước đó không còn tính riêng.
                if ($paid !== $sale->paid_amount || $sale->payment_method !== $oldMethod) {
                    $cashRefunded = 0;
                }
            } elseif ($customer === null) {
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
                if ($newTotal < $oldTotal) {
                    $delta = $oldTotal - $newTotal;

                    // Đơn có ghi nợ: cấn vào tổng nợ của khách, không chỉ nợ của đơn này.
                    $offset = $oldDebt > 0 ? min($delta, max($customer->debt_balance, 0)) : 0;
                    $refund = $delta - $offset;

                    // Cấn quá nợ của chính đơn này: phần vượt là tiền khách đã trả cho đơn,
                    // nay chuyển sang trả nợ cũ và ghi thành một lần thu nợ.
                    $surplus = max($offset - $oldDebt, 0);
                    $paid -= $refund + $surplus;

                    if ($paid < 0) {
                        throw DomainException::invalid(
                            'Khách đã trả nợ của đơn này bằng một lần thu nợ riêng nên phần giảm lớn hơn số tiền đã trả cho đơn. Hãy sửa hoặc đảo lần thu nợ đó trước, hoặc ghi khách trả hàng.',
                            'DEBT_WOULD_BE_NEGATIVE',
                        );
                    }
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

            // Đơn chuyển khoản sửa giảm thì vựa trả lại tiền mặt, ngân hàng vẫn giữ đủ số đã nhận. Sửa tăng lại thì
            // phần khách đưa thêm bù vào số đã trả lại trước, còn dư mới là tiền mới.
            if (! $corrected && $sale->payment_method === PaymentMethod::Transfer) {
                $back = min($cashRefunded, $extra - $change);
                $cashRefunded += $refund - $back;
                $cashGiven -= $back;
            }

            $sale->forceFill([
                'total_amount' => $newTotal,
                'paid_amount' => $paid,
                'debt_amount' => $newDebt,
                'cash_given' => $cashGiven,
                'change_amount' => $change,
                'cash_refund_amount' => $cashRefunded,
                'payment_status' => PaymentStatus::for($newTotal, $paid),
                'edited_at' => now(),
                'revision' => $sale->revision + 1,
            ])->save();

            if ($customer !== null && $newDebt !== $oldDebt) {
                $this->syncSaleDebt($sale, $customer, $shift, $user);
            }

            if ($customer !== null && $surplus > 0) {
                $this->debts->recordCollection($customer, $surplus, $shift, $user, $sale, 'Cấn nợ cũ khi sửa giảm đơn '.$sale->code);
            }

            $after = self::amounts($sale);
            $withMethod = $before['payment_method'] !== $after['payment_method'];
            $reason = isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null;

            // Mã đơn và số tiền trước, sau ghi thành chữ để Nhật ký của CRM hiện được ngay; số liệu đủ
            // nằm ở properties cho dòng thời gian của đơn (N02).
            Activity::log($stall->id, $user, 'sale.updated', $sale, [
                'code' => $sale->code,
                'before' => $before,
                'after' => $after,
                'lines_added' => count($added),
                'lines_removed' => $removed,
                'line_changes' => $changes,
                'reason' => $reason,
                'payment_corrected' => $corrected,
                'extra_cash' => $extra,
                'cash_refund' => $refund,
                'debt_offset' => $offset,
                'debt_before' => $debtBefore,
                'debt_after' => $customer?->debt_balance,
            ], $sale->code, self::amountsText($before, $withMethod), self::amountsText($after, $withMethod).($reason === null ? '' : '. Lý do: '.$reason));

            return [
                'sale' => $sale,
                'cash_refund' => $refund,
                'change' => $change,
                'debt_offset' => $offset,
                'debt_change' => $customer === null ? 0 : $customer->debt_balance - (int) $debtBefore,
                'collected' => $extra - $change,
                'line_changes' => $changes,
                'total_before' => $oldTotal,
            ];
        });
    }

    /**
     * Một dòng hàng đổi trong lần sửa đơn, ghi vào nhật ký để đối chiếu về sau. Dòng thêm mới không có số trước,
     * dòng bị bỏ không có số sau.
     *
     * @return array{product_name: string, packaging_label: string, unit_name: string, quantity_before: int|float|null, quantity_after: int|float|null, price_before: int|null, price_after: int|null}
     */
    private static function lineChange(Lot $lot, string $label, string $unit, ?int $qtyBefore, ?int $qtyAfter, ?int $priceBefore, ?int $priceAfter): array
    {
        return [
            'product_name' => $lot->product->name,
            'packaging_label' => $label,
            'unit_name' => $unit,
            'quantity_before' => Qty::num($qtyBefore),
            'quantity_after' => Qty::num($qtyAfter),
            'price_before' => $priceBefore,
            'price_after' => $priceAfter,
        ];
    }

    /**
     * Báo vựa biết thương lái vừa sửa đơn: món nào đổi, tiền phải thu hay trả lại khách, và lý do.
     * Tiền tính vào ca đang mở của vựa nên vựa phải biết để thu, trả và nộp cho đúng.
     *
     * @param  array{sale: Sale, cash_refund: int, debt_change: int, collected: int, line_changes: list<array{product_name: string, packaging_label: string, unit_name: string, quantity_before: int|float|null, quantity_after: int|float|null, price_before: int|null, price_after: int|null}>, total_before: int}  $result
     */
    private function notifyStall(Stall $stall, array $result, ?string $reason): void
    {
        $sale = $result['sale'];
        $qty = fn (int|float $value): string => str_replace('.', ',', (string) $value);
        $items = array_map(fn (array $c): string => match (true) {
            $c['quantity_before'] === null => sprintf('thêm %s %s %s', $qty($c['quantity_after'] ?? 0), $c['unit_name'], $c['product_name']),
            $c['quantity_after'] === null => sprintf('bỏ %s %s %s', $qty($c['quantity_before']), $c['unit_name'], $c['product_name']),
            $c['quantity_before'] !== $c['quantity_after'] => sprintf('%s từ %s thành %s %s', $c['product_name'], $qty($c['quantity_before']), $qty($c['quantity_after']), $c['unit_name']),
            default => sprintf('giá %s từ %s thành %s', $c['product_name'], self::money((int) $c['price_before']), self::money((int) $c['price_after'])),
        }, array_slice($result['line_changes'], 0, 3));
        $more = count($result['line_changes']) - count($items);

        $parts = array_filter([
            $items === [] ? null : implode('; ', $items).($more > 0 ? sprintf('; và %d món khác', $more) : ''),
            $sale->total_amount === $result['total_before'] ? null : sprintf('Tổng %s thành %s', self::money($result['total_before']), self::money($sale->total_amount)),
            $result['collected'] > 0 ? 'Thu thêm của khách '.self::money($result['collected']).', cộng vào tiền của ca' : null,
            $result['cash_refund'] > 0 ? 'Trả lại khách '.self::money($result['cash_refund']).' tiền mặt, trừ vào tiền của ca' : null,
            $result['debt_change'] === 0 ? null : sprintf('Nợ của khách %s %s', $result['debt_change'] > 0 ? 'tăng' : 'giảm', self::money(abs($result['debt_change']))),
            $reason === null || trim($reason) === '' ? null : 'Lý do: '.rtrim(trim($reason), '.'),
        ]);

        Notifier::stall($stall->id, 'sale.updated', 'Thương lái sửa đơn '.$sale->code, sprintf(
            '%s: %s.', $sale->customer->name ?? 'Khách lẻ', implode('. ', $parts),
        ), ['sale_id' => $sale->id]);
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    /**
     * Luật kiểm nội dung sửa đơn dùng chung cho app của vựa và CRM: các dòng hàng, tiền khách đưa thêm và bản của đơn
     * người sửa đang thấy.
     *
     * @return array<string, array<int, string>>
     */
    public static function editRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.id' => ['nullable', 'integer', 'distinct'],
            'lines.*.lot_id' => ['required_without:lines.*.id', 'nullable', 'integer'],
            'lines.*.packaging_id' => ['nullable', 'integer'],
            'lines.*.by_base_unit' => ['nullable', 'boolean'],
            'lines.*.unit_base_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            // 0đ là chưa chốt giá, như lúc tạo đơn.
            'lines.*.unit_price' => ['required_without:lines.*.id', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'extra_cash' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'revision' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Tính thử một lần sửa đơn: tiền và nợ sẽ ra sao nếu lưu, không ghi gì.
     *
     * Chạy đúng {@see self::saveUpdate()} trong một giao dịch rồi hủy giao dịch đó, nên kết quả và các lỗi
     * (lô không đủ hàng, khách lẻ chưa trả đủ, tiền đưa thêm quá nhiều...) giống hệt lúc lưu thật.
     * Tồn kho, sổ nợ, nhật ký ghi trong lúc tính đều bị hủy theo.
     *
     * @param  array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, paid_amount?: int|null, payment_method?: string|null, revision?: int|null}  $data
     * @return array{total_before: int, total_amount: int, paid_amount: int, debt_amount: int, payment_status: PaymentStatus, cash_refund: int, change: int, debt_offset: int, debt_change: int, debt_before: int|null, debt_after: int|null}
     */
    public function quoteUpdate(Stall $stall, User $user, int $saleId, array $data): array
    {
        $totalBefore = (int) Sale::query()->where('stall_id', $stall->id)->whereKey($saleId)->value('total_amount');

        DB::beginTransaction();

        try {
            $result = $this->saveUpdate($stall, $user, $saleId, $data);
            $sale = $result['sale'];
            $debtAfter = $sale->customer_id === null
                ? null
                : (int) Customer::query()->whereKey($sale->customer_id)->value('debt_balance');

            return [
                'total_before' => $totalBefore,
                'total_amount' => $sale->total_amount,
                'paid_amount' => $sale->paid_amount,
                'debt_amount' => $sale->debt_amount,
                'payment_status' => $sale->payment_status,
                'cash_refund' => $result['cash_refund'],
                'change' => $result['change'],
                'debt_offset' => $result['debt_offset'],
                'debt_change' => $result['debt_change'],
                'debt_before' => $debtAfter === null ? null : $debtAfter - $result['debt_change'],
                'debt_after' => $debtAfter,
            ];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Sửa số tiền khách sỉ đã trả cho đơn và hình thức trả, khi lúc bán bấm nhầm: đang trả đủ thành
     * ghi nợ, ghi nợ thành đã trả, hoặc trả một phần. Khách trả nợ sau khi mua thì ghi ở Thu nợ.
     *
     * Tiền dư của đơn đã trừ vào nợ cũ (lần thu nợ gắn với đơn) là cùng một lần đưa tiền nên theo hình
     * thức mới. Bớt số đã trả mà lần thu đó còn thì vô lý (chưa trả hết đơn mà đã trả nợ cũ): đảo trước.
     *
     * @return int Tiền khách đưa (`cash_given`) sau khi sửa: phần trả đơn cộng phần đã trừ nợ cũ.
     */
    private function correctPayment(Sale $sale, int $total, int $paid, PaymentMethod $method): int
    {
        if ($sale->customer_id === null) {
            throw DomainException::invalid('Khách lẻ luôn trả đủ nên không sửa số tiền đã trả được.', 'RETAIL_MUST_PAY_FULL');
        }

        if ($paid > $total) {
            throw DomainException::invalid(
                'Khách đã trả không được nhiều hơn tiền đơn. Phần trả nợ cũ hãy ghi ở Thu nợ.',
                'PAID_EXCEEDS_TOTAL',
                ['max_amount' => $total],
            );
        }

        $toOldDebt = (int) $sale->debtCollections()->whereNull('reversed_at')->sum('amount');

        if ($toOldDebt > 0 && $paid < $total && $paid < $sale->paid_amount) {
            throw DomainException::conflict(
                sprintf('Khách đưa dư ở đơn này và %sđ đã trừ vào nợ cũ. Vào Khách nợ đảo lần thu đó trước rồi mới bớt số đã trả.', number_format($toOldDebt, 0, ',', '.')),
                'SALE_HAS_DEBT_PAYMENT',
                ['debt_payment_amount' => $toOldDebt],
            );
        }

        // Không trả đồng nào thì ghi như đơn ghi nợ lúc bán.
        if ($paid + $toOldDebt === 0) {
            $method = PaymentMethod::Cash;
        }

        $this->assertBankMoneyKept($sale, $total, $paid, $method);

        if ($method !== $sale->payment_method) {
            $sale->payment_method = $method;
            $sale->debtCollections()->whereNull('reversed_at')->update(['payment_method' => $method]);
        }

        return $paid + $toOldDebt;
    }

    /**
     * Ngân hàng đã báo tiền về cho đơn thì không ghi lại thành ghi nợ, tiền mặt hay ít hơn số đã về.
     */
    private function assertBankMoneyKept(Sale $sale, int $total, int $paid, PaymentMethod $method): void
    {
        if ($paid === $sale->paid_amount && $method === $sale->payment_method) {
            return;
        }

        $received = (int) $sale->bankTransfers()->sum('amount');

        if ($received > 0 && ($method !== PaymentMethod::Transfer || $paid < min($received, $total))) {
            throw DomainException::conflict(
                sprintf('Ngân hàng đã báo nhận %sđ chuyển khoản cho đơn này nên không sửa thành ghi nợ, tiền mặt hay ít hơn số đó được.', number_format($received, 0, ',', '.')),
                'SALE_TRANSFER_RECEIVED',
                ['received_amount' => $received],
            );
        }
    }

    /**
     * Tiền của đơn để ghi vào nhật ký trước và sau khi sửa.
     *
     * @return array{total_amount: int, paid_amount: int, debt_amount: int, cash_given: int, payment_method: string}
     */
    private static function amounts(Sale $sale): array
    {
        return [
            'total_amount' => $sale->total_amount,
            'paid_amount' => $sale->paid_amount,
            'debt_amount' => $sale->debt_amount,
            'cash_given' => $sale->cash_given,
            'payment_method' => $sale->payment_method->value,
        ];
    }

    /**
     * Tiền của đơn viết thành một câu cho cột Trước, Sau của Nhật ký. $withMethod: kèm hình thức trả,
     * khi lần sửa đổi cả hình thức.
     *
     * @param  array{total_amount: int, paid_amount: int, debt_amount: int, cash_given: int, payment_method: string}  $amounts
     */
    private static function amountsText(array $amounts, bool $withMethod = false): string
    {
        $money = fn (int $value): string => number_format($value, 0, ',', '.').'đ';
        $method = $withMethod && $amounts['cash_given'] > 0 ? ' '.mb_strtolower(PaymentMethod::from($amounts['payment_method'])->label()) : '';

        return 'Tổng '.$money($amounts['total_amount']).', đã trả '.$money($amounts['paid_amount']).$method.', nợ '.$money($amounts['debt_amount']);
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
     * Quy cách ứng với cách bán theo đơn vị gốc của một lô: hệ số luôn là 1.
     * Lô nhập theo đơn vị gốc thì là quy cách của lô; sản phẩm có khai quy cách hệ số 1
     * thì lấy quy cách đó; không có thì dùng thẳng tên đơn vị gốc của sản phẩm.
     *
     * @param  iterable<int, ProductPackaging>  $packagings  Quy cách đang dùng của sản phẩm.
     * @return array{packaging_id: int|null, label: string, unit_name: string}
     */
    public static function baseUnitOf(Lot $lot, iterable $packagings): array
    {
        if ($lot->unit_base_qty === Qty::SCALE) {
            return ['packaging_id' => $lot->packaging_id, 'label' => $lot->packaging_label, 'unit_name' => $lot->unit_name];
        }

        foreach ($packagings as $packaging) {
            if ($packaging->base_qty === Qty::SCALE && $packaging->id !== $lot->packaging_id) {
                return ['packaging_id' => $packaging->id, 'label' => $packaging->label, 'unit_name' => $packaging->unit_name];
            }
        }

        return ['packaging_id' => null, 'label' => $lot->product->base_unit, 'unit_name' => $lot->product->base_unit];
    }

    /**
     * Kiểm và quy đổi các dòng của đơn theo lô và cách bán. Mỗi dòng bán theo một trong ba cách:
     * quy cách nhập của lô (hệ số của lô), đơn vị gốc (`by_base_unit`, hệ số 1), hoặc quy cách
     * khác của sản phẩm hoặc quy cách riêng của lô (hệ số mặc định, vựa sửa được bằng `unit_base_qty`).
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  Collection<int, Lot>  $lots
     * @return array<int, array{lot_id: int, product_id: int, product_name: string, packaging_id: int|null, packaging_label: string, unit_name: string, unit_base_qty: int, quantity: int, base_qty: int, unit_price: int, amount: int}>
     */
    private function prepareLines(array $lines, Collection $lots, bool $checkStock): array
    {
        $packagings = ProductPackaging::query()
            ->whereIn('product_id', $lots->pluck('product_id')->unique()->all())
            ->where(fn ($q) => $q->whereNull('lot_id')->orWhereIn('lot_id', $lots->modelKeys()))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $byProduct = $packagings->whereNull('lot_id')->groupBy('product_id');
        $byLot = $packagings->whereNotNull('lot_id')->groupBy('lot_id');
        $byId = $packagings->keyBy('id');

        $prepared = [];
        /** @var array<int, int> $needed */
        $needed = [];

        foreach ($lines as $line) {
            $lot = $lots->get((int) $line['lot_id']);

            if ($lot === null) {
                throw DomainException::invalid('Có lô không thuộc vựa này hoặc không còn tồn tại.', 'LOT_NOT_FOUND', ['lot_id' => (int) $line['lot_id']]);
            }

            $label = $lot->packaging_label;
            $unitName = $lot->unit_name;
            $unitBase = $lot->unit_base_qty;
            $packagingId = $lot->packaging_id;
            $factorEditable = false;

            if (filter_var($line['by_base_unit'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $base = self::baseUnitOf($lot, [...$byLot->get($lot->id, []), ...$byProduct->get($lot->product_id, [])]);
                $label = $base['label'];
                $unitName = $base['unit_name'];
                $unitBase = Qty::SCALE;
                $packagingId = $base['packaging_id'];
            } elseif (isset($line['packaging_id']) && (int) $line['packaging_id'] !== $lot->packaging_id) {
                $packaging = $byId->get((int) $line['packaging_id']);

                // Quy cách riêng của lô khác cũng không dùng được, dù cùng sản phẩm.
                if ($packaging === null || $packaging->product_id !== $lot->product_id || ($packaging->lot_id !== null && $packaging->lot_id !== $lot->id)) {
                    throw DomainException::invalid('Quy cách bán không hợp với sản phẩm của lô.', 'PACKAGING_INVALID', ['lot_id' => $lot->id]);
                }

                $label = $packaging->label;
                $unitName = $packaging->unit_name;
                $unitBase = $packaging->base_qty;
                $packagingId = $packaging->id;
                $factorEditable = $unitBase !== Qty::SCALE;
            }

            // Bịch, thùng thực tế khác hệ số mặc định thì vựa sửa hệ số ngay trên dòng bán.
            if (isset($line['unit_base_qty'])) {
                $factor = Qty::milli($line['unit_base_qty']);

                if ($factor !== $unitBase && ! $factorEditable) {
                    throw DomainException::invalid(
                        'Hệ số chỉ sửa được khi bán theo quy cách khác quy cách nhập của lô.',
                        'FACTOR_NOT_EDITABLE',
                        ['lot_id' => $lot->id, 'unit_base_qty' => Qty::num($unitBase)],
                    );
                }

                if ($factor <= 0) {
                    throw DomainException::invalid('Hệ số phải lớn hơn 0.', 'FACTOR_INVALID', ['lot_id' => $lot->id]);
                }

                $unitBase = $factor;
            }

            $qty = Qty::milli($line['quantity']);
            $base = Qty::toBase($qty, $unitBase);

            if ($qty <= 0 || $base <= 0) {
                throw DomainException::invalid('Số lượng phải lớn hơn 0.', 'QUANTITY_INVALID', ['lot_id' => $lot->id]);
            }

            $needed[$lot->id] = ($needed[$lot->id] ?? 0) + $base;

            if ($checkStock && $needed[$lot->id] > $lot->remaining_qty) {
                throw DomainException::conflict(
                    sprintf('%s không đủ hàng trong lô đã chọn.', $lot->productLabel()),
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
        return sprintf('DB-%s-%s-%03d', $stall->code, $shift->work_date->format('dmy'), $shift->codeNumber($seq, 'order_seq'));
    }

    /**
     * Hình thức của tiền khách đưa; không gửi thì là tiền mặt.
     *
     * @param  array<string, mixed>  $data
     */
    private static function method(array $data): PaymentMethod
    {
        return PaymentMethod::tryFrom((string) ($data['payment_method'] ?? '')) ?? PaymentMethod::Cash;
    }

    /**
     * Tiền trả lại khách là số vựa đã đưa cho khách theo màn Thanh toán (`expected_change`).
     * Nợ của khách đã đổi ở máy khác (thu nợ, sửa đơn), nhất là khi đơn được gửi bù sau lúc mất
     * mạng, thì tiền dư trừ vào nợ cũ khác đi và tiền trả lại tính lại không còn khớp: không lưu,
     * để vựa mở lại đơn xem rồi lưu bằng số đúng.
     *
     * @param  array<string, mixed>  $data
     * @param  array{paid: int, debt: int, debt_payment: int, change: int, status: PaymentStatus}  $pay
     */
    private static function assertExpectedChange(array $data, array $pay, ?int $debtBefore): void
    {
        if (! isset($data['expected_change']) || (int) $data['expected_change'] === $pay['change']) {
            return;
        }

        throw DomainException::conflict(
            sprintf(
                'Nợ của khách vừa đổi ở máy khác nên tiền trả lại không còn đúng. Tính lại thì trả lại khách %sđ, máy đã tính %sđ.',
                number_format($pay['change'], 0, ',', '.'),
                number_format((int) $data['expected_change'], 0, ',', '.'),
            ),
            'CHANGE_AMOUNT_DIFFERS',
            [
                'change_amount' => $pay['change'],
                'expected_change' => (int) $data['expected_change'],
                'debt_payment_amount' => $pay['debt_payment'],
                'debt_before' => $debtBefore,
            ],
        );
    }

    /**
     * Chuyển khoản thì không có tiền thối: số khách chuyển tối đa bằng tiền đơn cộng nợ cũ.
     * Nếu không, vựa phải đưa lại tiền mặt mà chốt ca không biết, tiền mặt và chuyển khoản lệch.
     *
     * @param  array{paid: int, debt: int, debt_payment: int, change: int, status: PaymentStatus}  $pay
     */
    private static function assertNoTransferChange(PaymentMethod $method, array $pay, int $given): void
    {
        if ($method === PaymentMethod::Transfer && $pay['change'] > 0) {
            throw DomainException::invalid(
                sprintf('Chuyển khoản không có tiền thối. Khách chỉ chuyển tối đa %sđ.', number_format($given - $pay['change'], 0, ',', '.')),
                'TRANSFER_OVERPAID',
                ['max_amount' => $given - $pay['change']],
            );
        }
    }
}
