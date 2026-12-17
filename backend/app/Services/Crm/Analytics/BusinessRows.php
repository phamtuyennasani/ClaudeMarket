<?php

namespace App\Services\Crm\Analytics;

use App\Enums\ReceiptStatus;
use App\Enums\ShiftStatus;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Shift;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\SalesReportQuestion;
use App\Services\Crm\StallReportService;
use App\Services\Crm\TodoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Một dòng gốc có khóa nhóm tách riêng với nhãn hiển thị. */
final class BusinessRows
{
    private const MAX_ROWS = 5000;

    public function __construct(private readonly StallReportService $reports) {}

    /** @return iterable<array<string,mixed>> */
    public function read(User $user, QueryPlan $plan): iterable
    {
        return match ($plan->dataset) {
            'shifts','sales' => $this->shifts($user, $plan),
            'receipts' => $this->receipts($user, $plan),
            'customers' => $this->customers($user, $plan),
            'stock' => $this->stock($user, $plan),
            default => abort(403),
        };
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Collection<int,T>
     */
    private function limited(Builder $query): Collection
    {
        $items = $query->limit(self::MAX_ROWS + 1)->get();
        if ($items->count() > self::MAX_ROWS) {
            SalesReportQuestion::ask('Có hơn 5.000 bản ghi cần đối chiếu. Bạn chọn một vựa hoặc khoảng ngày ngắn hơn nhé.');
        }

        return $items;
    }

    /** @return iterable<array<string,mixed>> */
    private function shifts(User $user, QueryPlan $p): iterable
    {
        $state = $p->args['state'] ?? 'all';
        $q = match ($state) {
            'pending' => app(TodoService::class)->unconfirmedShifts($user),
            'due' => app(TodoService::class)->dueShifts('close_alert_time', $user),
            default => CrmAccess::scope(Shift::query(), $user)
                ->when($state === 'confirmed', fn ($b) => $b->where('status', ShiftStatus::Closed)->whereNotNull('confirmed_at'))
                ->when(in_array($state, ['open', 'closed'], true), fn ($b) => $b->where('status', $state)),
        };
        $slot = $p->args['slot'] ?? 'all';
        $shifts = $this->limited($q->with('stall:id,name,code')
            ->when($p->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($slot !== 'all', fn ($b) => $b->where('slot', $slot))
            ->when($p->from, fn ($b) => $b->whereDate('work_date', '>=', $p->from)->whereDate('work_date', '<=', $p->to)));
        $needed = array_merge($p->metrics, array_column($p->args['filters'] ?? [], 'field'));
        $stats = [];
        if (array_intersect($needed, MetricRegistry::SALES)) {
            $shifts->load('closer:id,name');
            $stats = array_column($this->reports->summarize($shifts, null, null)['by_shift'], null, 'shift_id');
        }
        foreach ($shifts as $s) {
            $day = $s->work_date->format('Y-m-d');
            $label = $s->isOpen() ? 'Đang mở' : ($s->isPendingConfirm() ? 'Chờ xác nhận' : 'Đã xác nhận');
            $stat = $stats[$s->id] ?? [];
            if (($stat['lots_missing_bao_price'] ?? 0) > 0) {
                $stat['profit'] = $stat['net_profit'] = null;
            }
            yield [
                'keys' => ['stall' => $s->stall_id, 'shift' => $s->id],
                'stall' => $s->stall->code, 'day' => $day, 'month' => substr($day, 0, 7),
                'slot' => $s->slot->label(), 'state' => $label, 'shift' => $s->label().' · '.$s->stall->code,
                'shift_count' => 1, 'stall_count' => 1, 'due_amount' => $s->isPendingConfirm() ? $s->dueAmount() : null,
                'provisional' => $s->isOpen(), 'link' => route('crm.shifts.show', $s, false),
            ] + array_intersect_key($stat, array_flip(MetricRegistry::SALES));
        }
    }

    /** @return iterable<array<string,mixed>> */
    private function customers(User $user, QueryPlan $p): iterable
    {
        $items = $this->limited(CrmAccess::scope(Customer::query(), $user)->with('stall:id,code')
            ->when($p->stallId, fn ($b, $id) => $b->where('stall_id', $id)));
        foreach ($items as $c) {
            yield ['keys' => ['stall' => $c->stall_id, 'customer' => $c->id], 'stall' => $c->stall->code,
                'customer' => $c->name.' · '.$c->stall->code, 'customer_count' => 1, 'stall_count' => 1,
                'debt_balance' => (int) $c->debt_balance, 'link' => route('crm.customers.show', $c, false)];
        }
    }

    /** @return iterable<array<string,mixed>> */
    private function stock(User $user, QueryPlan $p): iterable
    {
        $items = $this->limited(CrmAccess::scope(Lot::query(), $user)
            ->when($p->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->where('remaining_qty', '>', 0)->with(['stall:id,code', 'product:id,name,base_unit', 'supplier:id,name']));
        foreach ($items as $lot) {
            yield ['keys' => ['stall' => $lot->stall_id, 'product' => $lot->product_id, 'supplier' => $lot->supplier_id ?? 0],
                'stall' => $lot->stall->code, 'product' => $lot->product->name, 'unit' => $lot->product->base_unit,
                'supplier' => $lot->supplier->name ?? 'Chưa rõ nhà vườn', 'lot_count' => 1, 'stall_count' => 1,
                'product_count' => 1, 'stock_qty' => $lot->remaining_qty];
        }
    }

    /** @return iterable<array<string,mixed>> */
    private function receipts(User $user, QueryPlan $p): iterable
    {
        $state = $p->args['state'] ?? 'all';
        $q = CrmAccess::scope(Receipt::query(), $user)
            ->when($p->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($p->from, fn ($b) => $b->whereDate('receipt_date', '>=', $p->from)->whereDate('receipt_date', '<=', $p->to))
            ->when($state !== 'all', fn ($b) => $b->where('status', $state));
        $receipts = $this->limited($q->with('stall:id,code'))->keyBy('id');
        $split = array_intersect($p->dimensions, ['product', 'supplier']);
        if (! $split) {
            foreach ($receipts as $r) {
                yield $this->receipt($r, null);
            }

            return;
        }
        $lines = $this->limited(ReceiptLine::query()->whereIn('receipt_id', $receipts->modelKeys())->with(['supplier:id,name', 'product:id,name']));
        foreach ($lines as $line) {
            yield $this->receipt($receipts->get($line->receipt_id), $line);
        }
    }

    /** @return array<string,mixed> */
    private function receipt(Receipt $r, ?ReceiptLine $line): array
    {
        $day = $r->receipt_date->format('Y-m-d');
        $short = $line ? $line->received_qty !== null && $line->received_qty < $line->expected_qty
            : $r->status === ReceiptStatus::Short || $r->short_confirmed_at !== null;

        return [
            'keys' => ['stall' => $r->stall_id, 'receipt' => $r->id, 'short_receipt' => $short ? $r->id : null,
                'product' => $line->product_id ?? 0, 'supplier' => $line->supplier_id ?? 0],
            'day' => $day, 'month' => substr($day, 0, 7), 'stall' => $r->stall->code, 'state' => $r->status->crmLabel(),
            'product' => $line->product->name ?? 'Chưa rõ mặt hàng', 'supplier' => $line->supplier->name ?? 'Chưa rõ nhà vườn',
            'receipt_count' => 1, 'short_count' => (int) $short, 'stall_count' => 1,
        ];
    }
}
