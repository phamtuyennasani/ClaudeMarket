<?php

namespace App\Services\Crm;

use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Services\DebtService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Model;

/** Các giao dịch tại vựa dùng chung báo giá, sổ nợ, kiểm tra tồn và quy tắc chốt ca với app. */
final class MamTrade
{
    public static function handles(string $key): bool
    {
        return in_array($key, ['sale_create', 'sale_update', 'sale_return', 'collection_create', 'collection_update', 'collection_reverse'], true);
    }

    private static function money(int $v): string
    {
        return number_format($v, 0, ',', '.').' đ';
    }

    public static function form(AssistantFields $f, string $key, Model $r, bool $lock): void
    {
        $stall = Stall::query()->where('is_active', true)->when($lock, fn ($q) => $q->lockForUpdate())->find($r instanceof Stall ? $r->id : (int) $r->getAttribute('stall_id'));
        if (! $stall) {
            AssistantOperations::invalid('Vựa đã ngừng hoạt động.');
        }
        $shift = Shift::query()->where('stall_id', $stall->id)->where('status', 'open')->latest('id')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $f->versions['shift'] = [$stall->id, $stall->code, $shift?->id, $shift?->work_date?->toDateString(), $shift?->slot?->value];
        $f->info[] = 'Vựa '.$stall->code.' · '.($shift ? $shift->label() : 'Sẽ mở ca khi ghi giao dịch').'. Người thực hiện là chủ CRM.';
        $f->info[] = 'Chỉ ghi sổ. CRM không chuyển tiền qua ngân hàng.';
        $methods = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản'];
        if ($r instanceof Customer || $r instanceof DebtCollection) {
            $old = $r instanceof DebtCollection ? $r : null;
            $customer = Customer::query()->where('stall_id', $stall->id)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail((int) ($old->customer_id ?? $r->getKey()));
            $f->versions['debt'] = [$customer->id, $customer->name, $customer->debt_balance];
            $f->info[] = 'Dư nợ hiện tại '.self::money($customer->debt_balance);
            if ($key === 'collection_reverse') {
                $f->add('reason', 'Lý do đảo thu', null, 'text', true);

                return;
            }
            $f->add('amount', 'Số tiền thu', $old?->amount, 'money', true);
            $f->add('payment_method', 'Cách nhận tiền', $old?->payment_method->value, 'select', true, $methods);
            $f->add('note', 'Ghi chú', $old?->note);

            return;
        }
        if ($r instanceof Sale) {
            $return = $key === 'sale_return';
            $rows = $labels = $units = [];
            $lines = $r->lines()->with('product')->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
            foreach ($lines as $line) {
                $left = $line->quantity - $line->returned_quantity;
                if ($return && ! $left) {
                    continue;
                }
                $labels[$line->id] = $line->product->name.' · '.$line->unit_name.' · lô '.$line->lot_id.' · '.self::money($line->unit_price).($return ? ' · còn trả '.Qty::num($left) : '');
                $units[$line->id] = [$line->unit_name, $line->packaging_label];
                $rows[] = $return ? ['line_id' => $line->id, 'quantity' => 0] : ['line_id' => $line->id, 'quantity' => Qty::num($line->quantity), 'unit_price' => $line->unit_price];
                $f->versions['lines'][] = $line->getAttributes();
            }
            if (! $rows) {
                AssistantOperations::invalid('Đơn này đã trả hết hàng.');
            }
            $cols = new AssistantFields;
            $cols->add('line_id', 'Mặt hàng', null, 'fixed', true, $labels);
            $cols->fields[0]['lineUnits'] = $units;
            $cols->add('quantity', $return ? 'Số lượng trả' : 'Số lượng mới', 0, 'qty', true);
            if (! $return) {
                $cols->add('unit_price', 'Đơn giá', null, 'money', true);
            }
            $f->table('lines', $return ? 'Trả hàng' : 'Sửa dòng', $cols, $rows);
            if ($return) {
                $f->add('note', 'Ghi chú');

                return;
            }
            $f->info[] = 'Đặt số lượng bằng 0 để bỏ một dòng. Mặt hàng trả lại sẽ nhập về đúng lô.';
            $f->add('extra_cash', 'Khách đưa thêm', 0, 'money', true);
        } else {
            $customers = Customer::query()->where('stall_id', $stall->id)->where('is_active', true)->orderBy('name')->get();
            $options = ['retail' => 'Khách lẻ'];
            foreach ($customers as $c) {
                $options[$c->id] = $c->name.' · '.($c->phone ?: '#'.$c->id);
            }
            $f->add('customer_id', 'Khách mua', null, 'select', true, $options);
            $f->add('cash_given', 'Khách đưa (nhập 0 nếu ghi nợ)', null, 'money', true);
            $f->add('payment_method', 'Cách nhận tiền', null, 'select', true, $methods);
        }
        $lots = Lot::query()->where('stall_id', $stall->id)->where('remaining_qty', '>', 0)->with(['product', 'supplier'])->orderBy('id')->get();
        $options = [];
        foreach ($lots as $lot) {
            $name = $lot->product->name.' · '.($lot->supplier->name ?? '').' · ';
            $suffix = ' · lô '.($lot->code ?: $lot->id);
            $options[$lot->id.':lot'] = $name.$lot->unit_name.$suffix.' · còn '.Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)).' · '.self::money((int) $lot->default_sale_price);
            if ($lot->unit_base_qty !== Qty::SCALE) {
                $options[$lot->id.':base'] = $name.$lot->product->base_unit.$suffix.' · còn '.Qty::num($lot->remaining_qty);
            }
        }
        if (! $options && $r instanceof Stall) {
            AssistantOperations::invalid('Vựa chưa có lô còn hàng.');
        }
        $cols = new AssistantFields;
        $cols->add('pick', 'Mặt hàng, đơn vị và lô', null, 'select', true, $options);
        $cols->add('quantity', 'Số lượng', null, 'qty', true);
        $cols->add('unit_price', 'Đơn giá bán', null, 'money', true);
        $new = $r instanceof Stall;
        $f->table($new ? 'lines' : 'extra', 'Mặt hàng bán', $cols, $new ? [$cols->defaults] : [], 100, $new ? 1 : 0);
    }

    /** @param array<string,mixed> $input
     * @return array{array<string,mixed>,list<string>}
     */
    public static function preview(User $user, string $key, int $id, array $input, bool $lock): array
    {
        abort_unless($user->isOwner(), 403);
        $record = (new AssistantSelection($user, $key, AssistantOperations::TASKS[$key][2]))->get((string) $id, $lock);
        $stall = $record instanceof Stall ? $record : Stall::findOrFail((int) $record->getAttribute('stall_id'));
        $extra = [];
        if ($record instanceof Customer || $record instanceof DebtCollection) {
            $balance = $record instanceof Customer ? $record->debt_balance : $record->customer->debt_balance;
            $old = $record instanceof DebtCollection ? $record->amount : 0;
            if ($key === 'collection_reverse') {
                if (mb_strlen($input['reason']) < 2) {
                    AssistantOperations::invalid('Cần lý do đảo thu ít nhất hai ký tự.');
                }
                $after = $balance + $old;
            } else {
                $after = $balance + $old - $input['amount'];
                if ($after < 0 || $input['amount'] < 1 || $input['amount'] > 100000000000) {
                    AssistantOperations::invalid('Số tiền thu phải dương và không vượt số nợ.');
                }
            }

            return [$input, ['Dư nợ sau giao dịch '.self::money($after)]];
        }
        $return = $key === 'sale_return';
        $edit = $key === 'sale_update';
        $lines = $returns = [];
        foreach ([...$input['lines'], ...($input['extra'] ?? [])] as $row) {
            if ($row['quantity'] < 0 || $row['quantity'] > 1000000 || (! $return && ($row['unit_price'] < 1 || $row['unit_price'] > 1000000000))) {
                AssistantOperations::invalid('Kiểm tra lại số lượng và đơn giá.');
            }
            if (isset($row['pick'])) {
                if ($row['quantity'] <= 0) {
                    AssistantOperations::invalid('Số lượng bán phải lớn hơn 0.');
                }
                [$lot,$unit] = explode(':', $row['pick']);
                $lines[] = ['lot_id' => (int) $lot, 'by_base_unit' => $unit === 'base', 'quantity' => $row['quantity'], 'unit_price' => $row['unit_price']];
            } elseif ($return) {
                $returns[] = ['sale_line_id' => (int) $row['line_id'], 'quantity' => (string) $row['quantity']];
            } else {
                $lines[] = ['id' => $row['line_id'], 'quantity' => $row['quantity'], 'unit_price' => $row['unit_price']];
            }
        }
        if (count($lines) > 100 || ($input['extra_cash'] ?? $input['cash_given'] ?? 0) > 100000000000) {
            AssistantOperations::invalid('Kiểm tra giới hạn 100 dòng và số tiền thanh toán.');
        }
        $customerId = $record instanceof Sale ? $record->customer_id : ($input['customer_id'] === 'retail' ? null : (int) $input['customer_id']);
        if ($customerId) {
            Customer::query()->where('stall_id', $stall->id)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($customerId);
        }
        $lotIds = array_column($lines, 'lot_id');
        if ($record instanceof Sale) {
            $lotIds = array_merge($lotIds, $record->lines()->pluck('lot_id')->all());
        }
        $stocks = Lot::query()->where('stall_id', $stall->id)->whereKey($lotIds)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->pluck('remaining_qty', 'id')->all();
        try {
            if ($return && $record instanceof Sale) {
                $q = app(ReturnService::class)->quote($record, $returns);
                $payload = ['lines' => $returns, 'note' => $input['note'], 'expected' => $q['cash_refund_amount']];
                $extra[] = 'Nhập lại kho · Cấn nợ '.self::money($q['debt_offset_amount']).' · Hoàn tiền mặt '.self::money($q['cash_refund_amount']);
            } elseif ($edit) {
                $payload = ['lines' => $lines, 'extra_cash' => $input['extra_cash']];
                $q = app(SaleService::class)->quoteUpdate($stall, $user, $id, $payload);
                $extra[] = 'Tiền hoàn '.self::money($q['cash_refund']).' · Tiền thừa '.self::money($q['change']).' · Cấn nợ '.self::money($q['debt_offset']);
            } else {
                $payload = ['lines' => $lines, 'customer_id' => $customerId, 'cash_given' => $input['cash_given'], 'payment_method' => $input['payment_method']];
                $q = app(SaleService::class)->quote($stall, $payload);
                $pay = $q['payment'];
                $extra[] = 'Trừ tồn theo lô · Ghi nợ '.self::money($pay['debt']).' · Thu nợ cũ '.self::money($pay['debt_payment']).' · Tiền thừa '.self::money($pay['change']);
                $payload['expected_change'] = $pay['change'];
            }
        } catch (DomainException $e) {
            AssistantOperations::invalid($e->getMessage());
        }
        array_unshift($extra, ($return ? 'Tổng giá trị trả ' : 'Tổng đơn ').self::money($q['total_amount']));
        if (isset($q['debt_after'])) {
            $extra[] = 'Dư nợ '.self::money($q['debt_before']).' → '.self::money($q['debt_after']);
        }
        $payload['_stock'] = $stocks;

        return [$payload, $extra];
    }

    /** @param array<string,mixed> $input
     * @return array{message:string}
     */
    public static function save(User $actor, string $key, int $id, array $input): array
    {
        abort_unless($actor->isOwner(), 403);
        $record = (new AssistantSelection($actor, $key, AssistantOperations::TASKS[$key][2]))->get((string) $id, true);
        $stall = $record instanceof Stall ? $record : Stall::findOrFail((int) $record->getAttribute('stall_id'));
        unset($input['_stock']);
        $debt = app(DebtService::class);
        try {
            $result = match ($key) {
                'sale_create' => app(SaleService::class)->create($stall, $actor, ['customer_id' => $input['customer_id'], 'cash_given' => $input['cash_given'], 'payment_method' => $input['payment_method'], 'expected_change' => $input['expected_change'], 'lines' => $input['lines']]),
                'sale_update' => app(SaleService::class)->update($stall, $actor, $id, ['lines' => $input['lines'], 'extra_cash' => $input['extra_cash']])['sale'],
                'sale_return' => app(ReturnService::class)->create($stall, $actor, $id, $input['lines'], $input['note'], $input['expected']),
                'collection_create' => $debt->collect($stall, $actor, $id, $input['amount'], $input['note'], PaymentMethod::from($input['payment_method'])),
                'collection_update' => $debt->updateCollection($stall,$actor,$id,$input['amount'],$input['note'],PaymentMethod::from($input['payment_method'])),
                'collection_reverse' => $debt->reverseCollection($stall,$actor,$id,$input['reason']),
                default => abort(403)
            };
        } catch (DomainException $e) {
            AssistantOperations::invalid($e->getMessage());
        }

        return ['message' => 'Đã ghi nhận · '.AssistantOperations::TASKS[$key][0].' · '.($result->code ?? '#'.$result->getKey()).' · '.$stall->code.'.'];
    }
}
