<?php

namespace App\Services\Crm;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\Product;
use App\Models\PushInstallation;
use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\NameMatch;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

final readonly class AssistantSelection
{
    public function __construct(private User $user, private string $tool, private string $kind) {}

    /** @return Builder<covariant Model> */
    private function records(): Builder
    {
        $user = $this->user;
        $q = match ($this->kind) {
            'sale' => CrmAccess::scope(Sale::query(), $user)->with(['stall','customer']),
            'collection' => CrmAccess::scope(DebtCollection::query(),$user)->whereNull('reversed_at')->with(['customer.stall','shift']),
            'product' => Product::query(),
            'supplier' => Supplier::query(),
            'customer' => CrmAccess::scope(Customer::query(), $user)->with('stall'),
            'stall' => CrmAccess::scope(Stall::query(), $user, 'id'),
            'staff' => CrmAccess::scope(User::query(), $user)->where('role', UserRole::StallStaff)->with('stall'),
            'team' => User::query()->where('role', UserRole::WholesaleStaff),
            'lot' => CrmAccess::scope(Lot::query(), $user)->with(['product', 'stall', 'receipt']),
            'receipt','payable' => CrmAccess::scope(Receipt::query(), $user)->with('stall'),
            'expense' => ReceiptExpense::query()->whereHas('receipt', fn ($b) => CrmAccess::scope($b, $user)->where('status', '!=', 'cancelled'))->with('receipt.stall'),
            'payment' => SupplierPayment::query()->whereHas('receipt', fn ($b) => CrmAccess::scope($b, $user))->with(['receipt.stall', 'supplier']),
            'shift' => CrmAccess::scope(Shift::query(), $user)->with('stall'),
            'device' => PushInstallation::query()->where('user_id', $user->id)->where('platform', 'web'),
            'notification' => $user->unreadNotifications()->getQuery(),
            default => abort(403)
        };
        if (preg_match('/_(stop|lock)$/', $this->tool)) {
            $q->where('is_active', true);
        }
        if (preg_match('/_(reopen|unlock)$/', $this->tool)) {
            $q->where('is_active', false);
        }
        match ($this->tool) {
            'sale_create' => $q->where('is_active',true),
            'collection_create' => $q->where('debt_balance','>',0),
            'collection_update' => $q->whereNull('sale_id')->whereHas('shift',fn ($b)=>$b->where('status','open')),
            'sale_update' => $q->whereHas('shift',fn ($b)=>$b->where('status','open'))->whereDoesntHave('returns'),
            'receipt_send' => $q->where('status', 'draft'),
            'receipt_update','receipt_cancel' => $q->whereIn('status', ['draft', 'waiting']),
            'receipt_receive' => $q->where('status', 'waiting'),
            'receipt_short' => $q->where('status', 'short'),
            'receipt_prices' => $q->whereIn('status', ['short', 'received']),
            'receipt_complete' => $q->where('status', 'received'),
            'receipt_remove_line' => $q->whereIn('status', ['short', 'received'])->whereHas('lines', fn ($b) => $b->where('received_qty', 0)),
            'expense_add' => $q->where('status', '!=', 'cancelled'),
            'shift_close' => $q->where('status', 'open'),
            'shift_confirm' => $q->where('status', 'closed')->whereNull('confirmed_at'),
            'adjust_stock' => $q->where(fn ($b) => $b->whereNull('receipt_id')->orWhereHas('receipt', fn ($r) => $r->where('status', '!=', 'completed'))),
            'lot_price' => $q->where('remaining_qty', '>', 0),
            'payable_paid' => $q->whereIn('id', app(PayableService::class)->query()->whereNull('sp.id')
                ->havingRaw('SUM(CASE WHEN lots.cost_price IS NULL THEN 1 ELSE 0 END) = 0')->select('lots.receipt_id'))->with('lots.supplier'),
            default => null
        };

        return $q;
    }

    public function get(string $id, bool $lock): Model
    {
        if (! preg_match($this->kind === 'notification' ? '/^[0-9a-f-]{36}$/i' : '/^[1-9][0-9]{0,17}$/D', $id)) {
            abort(404);
        }
        $q = $this->records()->whereKey($id);
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first() ?? AssistantOperations::invalid('Mục này đã thay đổi hoặc không còn trong phạm vi của bạn. Vui lòng chọn lại.');
    }

    /** @return array{candidates:list<array{id:string,label:string}>,more:bool} */
    public function search(string $query, string $stall, int $page): array
    {
        $items = [];
        $skip = ($page - 1) * 20;
        $word = VietText::fold(trim($query));
        $place = VietText::fold(trim($stall));
        $records = $this->records();
        // Lọc theo vựa trước khi tải các quan hệ và dựng nhãn từng ứng viên.
        if ($place !== '' && in_array($this->kind, ['sale','collection','stall','customer','staff','shift','receipt','payable','lot','expense','payment'], true)) {
            $ids = NameMatch::places($place, array_map(static fn (array $row): array => [$row['code'], $row['name']], array_column(CrmAccess::stalls($this->user), null, 'id')));
            if (! $ids) {
                return ['candidates'=>[], 'more'=>false];
            }
            match ($this->kind) {
                'stall' => $records->whereKey($ids),
                'expense', 'payment' => $records->whereHas('receipt', fn ($q) => $q->whereIn('stall_id', $ids)),
                'collection' => $records->whereHas('customer', fn ($q) => $q->whereIn('stall_id', $ids)),
                default => $records->whereIn('stall_id', $ids),
            };
        }
        // “Thu nợ cô Ba” vẫn tìm ra khách lưu tên “Ba”: không có kết quả thì thử lại sau khi bỏ từ xưng hô.
        $core = NameMatch::core($word);
        $more = false;
        foreach ($core !== '' && $core !== NameMatch::plain($word) ? [$word, $core] : [$word] as $needle) {
            $left = $skip;
            foreach ((clone $records)->orderByDesc('id')->lazy(100) as $record) {
                $label = $this->label($record);
                if (! str_contains(VietText::fold($label), $needle)) {
                    continue;
                }
                if ($left > 0) {
                    $left--;

                    continue;
                }
                if (count($items) === 20) {
                    $more = true;
                    break;
                }
                $items[] = ['id' => (string) $record->getKey(), 'label' => $label];
            }
            if ($items || $left < $skip) {
                break;
            }
        }

        return ['candidates' => $items, 'more' => $more];
    }

    public function label(Model $record): string
    {
        $r = $record;
        $name = match (true) {
            $r instanceof Sale => $r->code.' · '.$r->stall?->code.' · '.($r->customer->name ?? 'Khách lẻ').' · '.number_format($r->total_amount,0,',','.').' đ',
            $r instanceof DebtCollection => ($r->code ?: 'Lần thu '.$r->id).' · '.$r->customer?->name.' · '.$r->customer?->stall?->code.' · '.number_format($r->amount,0,',','.').' đ · '.$r->payment_method->label(),
            $r instanceof Product => $r->name.' · '.$r->base_unit,
            $r instanceof Supplier,$r instanceof Stall => $r->code.' · '.$r->name.' '.($r->phone ?? ''),
            $r instanceof Customer,$r instanceof User => $r->name.' · '.$r->phone.' '.($r->stall->code ?? ''),
            $r instanceof Lot => ($r->code ?? 'Lô '.$r->id).' · '.$r->product?->name.' · '.$r->stall?->code.' · '.($r->receipt->code ?? '').' · còn '.Qty::num(Qty::toUnits($r->remaining_qty, $r->unit_base_qty)).' '.$r->unit_name,
            $r instanceof Receipt => $r->code.' · '.$r->stall?->code.' · '.$r->receipt_date->format('d/m/Y').' · '.$r->status->crmLabel().($this->kind === 'payable' ? ' · '.$r->lots->pluck('supplier.name')->filter()->unique()->implode(', ') : ''),
            $r instanceof ReceiptExpense => $r->receipt?->code.' · '.$r->receipt?->stall?->code.' · '.$r->kind.' · '.number_format($r->amount, 0, ',', '.').' đ '.($r->note ?? ''),
            $r instanceof SupplierPayment => $r->receipt?->code.' · '.$r->receipt?->stall?->code.' · '.$r->supplier?->name.' · '.number_format($r->amount, 0, ',', '.').' đ',
            $r instanceof Shift => $r->stall?->code.' · '.$r->stall?->name.' · '.$r->label().'/'.$r->work_date->format('Y'),
            $r instanceof DatabaseNotification => ($r->data['title'] ?? 'Thông báo').' · '.($r->data['body'] ?? ''),
            $r instanceof PushInstallation => 'Trình duyệt '.substr($r->installation_id, -6).' · '.($r->last_seen_at?->format('d/m/Y H:i') ?? ''),
            default => abort(403),
        };

        return trim($name);
    }
}
