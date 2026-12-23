<?php

namespace App\Services\Crm;

use App\Enums\UserRole;
use App\Http\Controllers\Crm\System\ActivityController;
use App\Http\Controllers\Crm\System\NotificationController;
use App\Http\Presenters\CrmPresent;
use App\Models\ActivityLog;
use App\Models\BankTransfer;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\PushInstallation;
use App\Models\Receipt;
use App\Models\ShiftCount;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LotStats;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;

/** Bảng chi tiết ở CRM. Lượt diễn giải chỉ nhận một số chỉ số được chọn riêng. */
final class AssistantInsights
{
    public const SECTIONS = [
        'receipt_detail' => ['receipts', 'Chi tiết phiếu nhập'],
        'customer_ledger' => ['customers', 'Sổ công nợ khách'],
        'shifts' => ['shifts', 'Chi tiết ca'],
        'stock' => ['stock', 'Lô còn hàng'],
        'stock_aging' => ['stock', 'Tồn lâu'],
        'closed_lots' => ['closed_lots', 'Tồn đã chốt'],
        'adjustments' => ['adjustments', 'Lịch sử điều chỉnh tồn'],
        'lot_profit' => ['lot_profit', 'Lợi nhuận theo lô'],
        'shrinkage' => ['shrinkage', 'Hao hụt'],
        'hub_profit' => ['hub_profit', 'Lợi nhuận thương lái'],
        'dashboard' => ['dashboard', 'Tổng quan vựa'],
        'stall_revenue' => ['stall_revenue', 'Doanh số từng vựa'],
        'overview_hub' => ['overview_hub', 'Tổng quan thương lái'],
        'supplier_overview' => ['supplier_overview', 'Tổng quan nhà cung cấp'],
        'announcements' => ['notifications', 'Thông báo đã gửi'],
        'activity' => ['activity', 'Nhật ký thao tác'],
        'transfers' => ['transfers', 'Nhật ký chuyển khoản'],
        'account' => ['account', 'Tài khoản của tôi'],
        'devices' => ['account', 'Thiết bị nhận thông báo'],
        'settings' => ['settings', 'Cấu hình CRM'],
        'team' => ['team', 'Nhân viên và quyền thương lái'],
    ];

    public const DATED = ['shifts', 'closed_lots', 'adjustments', 'lot_profit', 'shrinkage', 'hub_profit', 'dashboard', 'stall_revenue', 'overview_hub', 'supplier_overview', 'activity', 'transfers'];

    public const OPTIONAL_PERIOD = ['receipts', 'sales', 'returns', 'receipt_detail', 'customer_ledger', 'shifts_open', 'shifts_due', 'shifts_pending'];

    public const SCOPED = ['receipt_detail', 'customer_ledger', 'stock', 'stock_aging', ...self::DATED];

    /** @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function answer(User $user, string $key, array $args, ?AssistantBrief $brief = null, ?int $recordId = null): array
    {
        [$page,$title] = self::SECTIONS[$key];
        $pages = AssistantDirectory::pages($user);
        abort_unless(isset($pages[$page]) && in_array($key, AssistantDirectory::resources($user), true), 403);
        $source = route('crm.'.$pages[$page][1], [], false);
        $stall = isset($args['stall']) ? AssistantDirectory::stallId($user, $args['stall']) : null;
        if (isset($args['stall']) && (! $stall || ! in_array($key, self::SCOPED, true))) {
            SalesReportQuestion::ask('Mình chưa xác định được vựa cho mục này. Bạn kiểm tra lại mã vựa nhé.');
        }
        if ($stall) {
            $title .= ' · '.$args['stall'];
        }
        $q = VietText::fold(trim($args['query'] ?? ''));
        $dated = in_array($key, self::DATED, true) || (isset($args['period']) && in_array($key, self::OPTIONAL_PERIOD, true));
        if ((isset($args['status']) && $key !== 'receipt_detail') || (! $dated && isset($args['period']))) {
            SalesReportQuestion::ask('Mục này không hỗ trợ bộ lọc đó. Bạn thử lại giúp mình nhé.');
        }
        if (! isset($args['period']) && array_intersect(['days', 'from', 'to'], array_keys($args))) {
            SalesReportQuestion::ask('Bạn cho mình biết rõ khoảng thời gian cần xem nhé.');
        }
        if ($q !== '' && in_array($key, ['dashboard', 'stall_revenue', 'overview_hub', 'account', 'devices', 'settings'], true)) {
            SalesReportQuestion::ask('Bạn chọn vựa hoặc khoảng ngày thay cho từ khóa ở mục này nhé.');
        }
        [$from,$to] = ReportPeriod::resolve($dated && isset($args['period']) ? $args : ['period' => 'last_days', 'days' => 7], []);
        if ($dated) {
            $title .= ' · '.$from->format('d/m/Y').' – '.$to->format('d/m/Y');
        }
        $start = $from->utc();
        $end = $to->addDay()->utc();
        $cost = CrmAccess::seesCost($user);
        $rows = $facts = [];
        $money = static fn ($n): string => $n === null ? 'chưa đủ giá' : number_format((float) $n, 0, ',', '.').' đ';
        $match = static fn (string $s): bool => str_contains(VietText::fold($s), $q);
        $lots = static fn () => CrmAccess::scope(Lot::query(), $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('code', 'like', '%'.$q.'%')->orWhereHas('product', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%'))))->with(['stall', 'product', 'receipt', 'supplier']);
        switch ($key) {
            case 'receipt_detail':
                $records = CrmAccess::scope(Receipt::query(), $user)->when($recordId, fn ($b, $id) => $b->whereKey($id))->when($dated, fn ($b) => $b->whereDate('receipt_date', '>=', $from->toDateString())->whereDate('receipt_date', '<=', $to->toDateString()))->when($args['status'] ?? null, fn ($b, $status) => $b->where('status', $status))->when($stall, fn ($b) => $b->where('stall_id', $stall))->when($q !== '', fn ($b) => $b->where('code', 'like', '%'.$q.'%'))->with(['stall', 'lines.product', 'lines.supplier', 'lines.lot'])->latest('id')->limit(20)->get();
                foreach ($records as $record) {
                    $detail = [$record->status->crmLabel().' · '.$record->receipt_date->format('d/m/Y')];
                    foreach ($record->lines as $line) {
                        $part = $line->product?->name.' · '.$line->supplier?->name.' · '.Qty::num($line->expected_qty).' '.$line->unit_name;
                        if ($line->received_qty !== null) {
                            $part .= ' · nhận '.Qty::num($line->received_qty);
                        }
                        $price = $line->lot ?? $line;
                        if ($price->default_sale_price !== null) {
                            $part .= ' · bán '.$money($price->default_sale_price);
                        }
                        if ($price->bao_price !== null) {
                            $part .= ' · báo '.$money($price->bao_price);
                        }
                        if ($cost && $price->cost_price !== null) {
                            $part .= ' · vốn '.$money($price->cost_price);
                        }
                        $detail[] = $part;
                    }
                    if ($record->note) {
                        $detail[] = $record->note;
                    }
                    $rows[] = [$record->code.' · '.$record->stall->code, implode("\n", $detail), route('crm.receipts.show', $record, false), AssistantDirectory::receiptLinks($user, $record)];
                }
                break;
            case 'customer_ledger':
                // “Cô Ba” vẫn ra khách lưu tên “Ba”: thêm các tên khớp sau khi bỏ từ xưng hô hoặc sai một ký tự.
                $near = $q !== '' && ! $recordId ? AssistantNames::customers($user, $stall, $q)['ids'] : [];
                $customers = CrmAccess::scope(Customer::query(), $user)->when($recordId, fn ($b, $id) => $b->whereKey($id))->when($stall, fn ($b) => $b->where('stall_id', $stall))->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('search_name', 'like', '%'.$q.'%')->orWhere('phone', $q)->orWhereIn('id', $near)))->orderByDesc('debt_balance')->with(['stall', 'debtEntries' => fn ($b) => $b->when($dated, fn ($b) => $b->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end))->orderByDesc('occurred_at')->orderByDesc('id')->limit(20)])->limit(20)->get();
                foreach ($customers as $customer) {
                    $facts[] = ['label' => $customer->name.' · '.$customer->stall->code, 'debt_balance' => $customer->debt_balance];
                    $lines = ['Dư nợ hiện tại '.$money($customer->debt_balance).' · tối đa 20 bút toán gần nhất'];
                    foreach ($customer->debtEntries as $entry) {
                        $lines[] = MarketTime::local($entry->occurred_at)->format('d/m/Y').' · '.$entry->type->label().' '.$money($entry->amount).' · còn '.$money($entry->balance_after);
                    }
                    $rows[] = [$customer->name.' · '.$customer->stall->code, implode("\n", $lines), route('crm.customers.show', $customer, false), AssistantDirectory::links($user, $customer->id, 'customer_update')];
                }
                break;
            case 'stock':case 'stock_aging':
                $aging = (int) config('market.aging_days', 2);
                if ($key === 'stock_aging') {
                    $title .= ' · quá '.$aging.' ngày';
                }
                $items = $lots()->where('remaining_qty', '>', 0)->when($key === 'stock_aging', fn ($b) => $b->where('received_at', '<', MarketTime::today()->subDays($aging)->utc()))->orderBy('received_at')->limit(20)->get();
                foreach ($items as $lot) {
                    $facts[] = ['label' => $lot->product->name.' · '.$lot->stall->code.' · '.$lot->code, 'unit' => $lot->product->base_unit, 'stock_qty' => Qty::num($lot->remaining_qty)];
                    $rows[] = [$lot->product->name.' · '.$lot->stall->code.' · '.$lot->code, Qty::num($lot->remaining_qty).' '.$lot->product->base_unit.' · nhận '.MarketTime::local($lot->received_at)->format('d/m/Y').' · giá bán '.$money($lot->default_sale_price).'/'.$lot->unit_name, null, AssistantDirectory::links($user, $lot->id, 'lot_price', ...($lot->receipt?->status->value === 'completed' ? [] : ['adjust_stock']))];
                }
                break;
            case 'closed_lots':case 'shrinkage':
                $counts = ShiftCount::query()->whereHas('shift', fn ($b) => CrmAccess::scope($b, $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->where('status', 'closed')->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString()))
                    ->when($q !== '', fn ($b) => $b->whereHas('lot.product', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%')))
                    ->when($key === 'shrinkage', fn ($b) => $b->where('shrink_qty', '>', 0))->with(['shift.stall', 'lot.product'])->latest('shift_id')->get();
                foreach ($counts->groupBy('lot.product.base_unit') as $unit => $items) {
                    $rows[] = ['Tổng hao hụt · '.$items->count().' dòng', Qty::num((int) $items->sum('shrink_qty')).' '.$unit];
                }
                foreach ($counts->take(20) as $c) {
                    $rows[] = [$c->shift->label().' · '.$c->shift->stall->code.' · '.$c->lot->product->name.' '.$c->lot->code, 'Sổ '.Qty::num($c->book_qty).' · đếm '.Qty::num($c->counted_qty).' · hao '.Qty::num($c->shrink_qty).' '.$c->lot->product->base_unit];
                }
                break;
            case 'adjustments':
                $items = CrmAccess::scope(StockAdjustment::query(), $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->where('created_at', '>=', $start)->where('created_at', '<', $end)->with(['lot.product', 'stall'])->when($q !== '', fn ($b) => $b->whereHas('lot.product', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%')))->latest('id')->limit(20)->get();
                foreach ($items as $a) {
                    $rows[] = [$a->stall->code.' · '.$a->lot->product->name.' · '.$a->lot->code, Qty::num($a->before_qty).' → '.Qty::num($a->after_qty).' '.$a->lot->product->base_unit.' · '.$a->note];
                }
                break;
            case 'lot_profit':
                $items = $lots()->where('received_at', '>=', $start)->where('received_at', '<', $end)->latest('received_at')->get();
                $stats = app(LotStats::class)->forLots($items->modelKeys());
                $profit = 0;
                $missing = 0;
                foreach ($items as $lot) {
                    $data = CrmPresent::lot($lot, $cost, $stats[$lot->id]);
                    if ($data['stall_profit'] === null) {
                        $missing++;
                    } else {
                        $profit += $data['stall_profit'];
                    }
                    if (count($rows) < 20) {
                        $rows[] = [$lot->product->name.' · '.$lot->stall->code.' · '.$lot->code, 'Tiền bán '.$money($data['sold_amount']).' · lãi vựa '.$money($data['stall_profit']).($cost ? ' · lãi thương lái '.$money($data['hub_profit']) : '')];
                    }
                }
                if ($items->isNotEmpty()) {
                    array_unshift($rows, ['Lãi vựa trên '.($items->count() - $missing).' lô đủ giá', $money($missing === $items->count() ? null : $profit).' · '.$missing.' lô thiếu giá báo']);
                }
                break;
            case 'shifts':case 'dashboard':case 'stall_revenue':
                $svc = app(StallReportService::class);
                $report = $svc->summarize($svc->shifts($user, $from, $to, $stall), $from, $to);
                $detail = static fn ($item) => $item['orders_count'].' đơn · doanh thu '.$money($item['revenue']).' · đã thu '.$money($item['collected']).' · chi '.$money($item['expenses_total']);
                if ($key !== 'shifts') {
                    $columns = array_flip(['orders_count','revenue','collected','expenses_total']);
                    $facts[] = array_intersect_key($report['totals'], $columns);
                    $rows[] = ['Tổng trong kỳ', $detail($report['totals'])];
                }
                if ($key === 'shifts') {
                    foreach (array_reverse($report['by_shift']) as $s) {
                        $name = $s['label'].' · '.$s['stall_name'];
                        if ($match($name)) {
                            $rows[] = [$name, $detail($s).' · '.($s['status'] === 'open' ? 'Đang mở' : ($s['confirm_status'] === 'pending' ? 'Chờ xác nhận' : 'Đã xác nhận')), route('crm.shifts.show', $s['shift_id'], false), $s['confirm_status'] === 'confirmed' ? null : AssistantDirectory::links($user, $s['shift_id'], $s['status'] === 'open' ? 'shift_close' : 'shift_confirm')];
                        }
                    }
                } else {
                    foreach (array_slice($report['by_stall'], 0, 3) as $s) {
                        $facts[] = ['label' => $s['stall_code'].' · '.$s['stall_name']] + array_intersect_key($s, $columns);
                    }
                    foreach ($report['by_stall'] as $s) {
                        $rows[] = [$s['stall_code'].' · '.$s['stall_name'], $detail($s)];
                    }
                }
                break;

            case 'overview_hub':case 'hub_profit':
                if (CrmAccess::canView($user, 'reports_hub')) {
                    $filters = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
                    if ($stall) {
                        $filters['stall_id'] = $stall;
                    }
                    if ($q !== '') {
                        $found = AssistantNames::products($q)['ids'];
                        if (count($found) !== 1) {
                            SalesReportQuestion::ask('Bạn ghi đúng tên một sản phẩm để mình tính lợi nhuận nhé.');
                        }
                        $filters['product_id'] = $found[0];
                    }
                    $report = app(HubProfitService::class)->report($user, $filters);
                    $summary = $report['summary'];
                    $facts[] = ['hub_profit' => $summary['profit'], 'missing_prices' => $summary['missing_prices'], 'lots_count' => $summary['lots_count']];
                    $rows[] = ['Lợi nhuận thương lái trước chi phí · '.$summary['lots_count'].' lô', $money($summary['profit']).' · '.$summary['missing_prices'].' lô thiếu giá'];
                    foreach ($report['by_stall'] as $s) {
                        $rows[] = [$s['stall_name'], $money($s['profit']).' · '.$s['lots_count'].' lô · '.$s['missing_prices'].' thiếu giá'];
                    }
                }
                if ($key === 'overview_hub' && CrmAccess::canView($user, 'receipts')) {
                    $items = CrmAccess::scope(Receipt::query(), $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->whereDate('receipt_date', '>=', $from->toDateString())->whereDate('receipt_date', '<=', $to->toDateString())->selectRaw('status,count(*) as total_receipts')->groupBy('status')->get();
                    foreach ($items as $item) {
                        $rows[] = [$item->status->crmLabel(), $item->getAttribute('total_receipts').' phiếu'];
                    }
                }
                break;
            case 'supplier_overview':
                $suppliers = Supplier::query()->when($q !== '', fn ($b) => $b->where('search_name', 'like', '%'.$q.'%')->orWhere('code', $q))->pluck('name', 'id');
                $items = CrmAccess::scope(app(PayableService::class)->query(), $user, 'receipts.stall_id')->when($stall, fn ($b) => $b->where('receipts.stall_id', $stall))->whereIn('lots.supplier_id', $suppliers->keys())->get()->groupBy('supplier_id');
                foreach ($items as $id => $group) {
                    $outstanding = $group->whereNull('payment_id');
                    $pending = $outstanding->where('missing_cost', 0);
                    $paid = $group->whereNotNull('payment_id')->filter(fn ($p) => $p->paid_on >= $from->toDateString() && $p->paid_on <= $to->toDateString());
                    $purchased = $group->where('missing_cost', 0)->filter(fn ($p) => $p->received_at >= $start->toDateTimeString() && $p->received_at < $end->toDateTimeString());
                    $rows[] = [$suppliers->get($id), 'Nhận trong kỳ '.$money($purchased->sum('amount')).' · trả trong kỳ '.$money($paid->sum('paid_amount')).($paid->sum('discount_amount') > 0 ? ', được bớt '.$money($paid->sum('discount_amount')) : '').' · còn nợ mọi kỳ '.$money($pending->sum('amount')).' · '.($outstanding->count() - $pending->count()).' khoản chờ giá vốn'];
                }
                break;
            case 'announcements':
                foreach (app(NotificationController::class)->sent($user) as $a) {
                    if ($match($a['title'].' '.$a['body'])) {
                        $rows[] = [$a['title'].' · '.$a['read_count'].'/'.$a['recipients_count'].' đã đọc', $a['body']];
                    }
                }
                break;
            case 'activity':
                $logs = ActivityController::visible(ActivityLog::query(), $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->where('created_at', '>=', $start)->where('created_at', '<', $end)->latest('id');
                $logs->chunkByIdDesc(100, function ($items) use (&$rows, $cost, $match) {
                    foreach (CrmPresent::activities($items->filter(fn ($log) => $cost || ! CrmPresent::activityNeedsCost($log))) as $a) {
                        $text = ($a['user']['name'] ?? 'Hệ thống').' · '.$a['action_label'].' · '.$a['target'];
                        if ($match($text)) {
                            $rows[] = [$text, ($a['stall']['code'] ?? '').' · '.$a['created_at']];
                        }
                        if (count($rows) >= 20) {
                            return false;
                        }
                    }

                    return true;
                });
                break;
            case 'transfers':
                $items = CrmAccess::scope(BankTransfer::query(), $user)->when($stall, fn ($b) => $b->where('stall_id', $stall))->whereRaw('COALESCE(transacted_at, created_at) >= ? AND COALESCE(transacted_at, created_at) < ?', [$start, $end])->latest('id')->lazy(100);
                foreach ($items as $item) {
                    $label = ($item->matched_code ?? $item->reference_code ?? 'Giao dịch').' · '.MarketTime::local($item->transacted_at ?? $item->created_at)->format('d/m/Y H:i');
                    if ($match($label)) {
                        $rows[] = [$label, $money($item->amount).' · '.match ($item->status) {
                            'matched' => 'Đã khớp','outgoing' => 'Tiền ra',default => 'Chưa khớp'
                        }];
                    }
                    if (count($rows) >= 20) {
                        break;
                    }
                }
                break;
            case 'team':
                foreach (User::query()->where('role', UserRole::WholesaleStaff)->orderBy('name')->get() as $member) {
                    if (! $match($member->name.' '.$member->phone)) {
                        continue;
                    }
                    $features = [];
                    foreach (CrmAccess::levels($member) as $feature => $level) {
                        if ($level > 0) {
                            $features[] = CrmAccess::FEATURES[$feature]['label'].($level === 2 ? ' (thao tác)' : ' (xem)');
                        }
                    }
                    $rows[] = [$member->name.' · '.$member->phone, ($member->is_active ? 'Đang hoạt động' : 'Đã khóa').' · '.($member->stall_scope === 'selected' ? $member->scopedStalls()->pluck('code')->implode(', ') : 'Tất cả vựa')."\n".implode("\n", $features), null, AssistantDirectory::links($user, $member->id, 'team_authorize', 'team_edit')];
                }
                break;
            case 'account':
                $rows[] = [$user->name, $user->phone.' · '.($user->isOwner() ? 'Thương lái' : 'Nhân viên thương lái')];
                $rows[] = ['Tự mở hướng dẫn', $user->tours_auto ? 'Đã bật' : 'Đã tắt'];
                break;
            case 'devices':
                foreach (PushInstallation::query()->where('user_id', $user->id)->where('platform', 'web')->get() as $d) {
                    $rows[] = ['Trình duyệt '.substr($d->installation_id, -6), $d->permission_status === 'authorized' ? 'Đã bật' : 'Chưa bật'];
                }
                break;
            case 'settings':
                $settings = new AssistantForm($user, 'settings_edit', null, false);
                $settings->build();
                foreach ($settings->fields as $field) {
                    $rows[] = [$field['label'], (string) $settings->defaults[$field['key']]];
                }
                $ai = app(ReportAiSettings::class)->status();
                $rows[] = ['Dịch vụ AI', $ai['configured'] ? $ai['model'].' · '.$ai['base_url'] : 'Chưa kết nối'];
                break;
        }

        if ($recordId !== null) {
            abort_unless($rows !== [], 404);
        }
        $brief?->lookup($key, $facts);

        return ['kind' => 'lookup', 'title' => $title, 'source' => $source, 'resource' => $key, 'rows' => array_slice($rows, 0, 20), 'open' => false];
    }
}
