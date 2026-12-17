<?php

namespace App\Services\Crm;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Qty;
use App\Support\VietText;

final class AssistantDirectory
{
    /** Các nhóm dùng chung bộ lọc và phân quyền với số đếm ở thanh bên. */
    private const RECEIPT_TASKS = [
        'receipts_waiting' => ['waiting', 'Phiếu chờ nhận hàng'],
        'receipts_short' => ['short', 'Phiếu nhận thiếu hàng'],
        'receipts_overdue' => ['bao_overdue', 'Phiếu quá hạn báo giá'],
        'receipts_missing_cost' => ['missing_cost', 'Phiếu thiếu giá vốn'],
    ];

    private const SHIFT_TASKS = [
        'shifts_due' => ['unclosed_shifts', 'Ca đến hạn chưa chốt'],
        'shifts_pending' => ['unconfirmed_shifts', 'Ca chờ xác nhận'],
    ];

    /** @return array<string,array{string,string}> */
    public static function pages(User $user): array
    {
        $pages = [
            'dashboard' => ['Tổng quan vựa', 'dashboard'],
            'overview_hub' => ['Tổng quan thương lái', 'overview.hub'],
            'account' => ['Tài khoản của tôi', 'account.show'],
            'notifications' => ['Thông báo', 'notifications.index'],
        ];
        foreach ([
            'products' => ['Sản phẩm', 'catalog.products.index', 'cat_products'],
            'suppliers' => ['Nhà cung cấp', 'catalog.suppliers.index', 'cat_suppliers'],
            'stalls' => ['Vựa', 'catalog.stalls.index', 'cat_stalls'],
            'staff' => ['Nhân viên vựa', 'catalog.staff.index', 'cat_staff'],
            'receipts' => ['Phiếu nhập hàng', 'receipts.index', 'receipts'],
            'stock' => ['Tồn kho', 'stock.index', 'stock'],
            'closed_lots' => ['Tồn đã chốt', 'stock.closed', 'stock'],
            'adjustments' => ['Điều chỉnh tồn', 'adjustments.index', 'adjustments'],
            'sales' => ['Đơn bán', 'sales.index', 'sales'],
            'returns' => ['Khách trả hàng', 'returns.index', 'sales'],
            'shifts' => ['Ca và chốt ca', 'shifts.index', 'shifts'],
            'customers' => ['Khách của vựa', 'customers.index', 'customers'],
            'payables' => ['Công nợ nhà cung cấp', 'payables.index', 'payables'],
            'supplier_overview' => ['Tổng quan nhà cung cấp', 'overview.suppliers', 'payables'],
            'hub_profit' => ['Lợi nhuận thương lái', 'reports.hub-profit', 'reports_hub'],
            'stall_revenue' => ['Doanh thu vựa', 'reports.stall-revenue', 'reports_stall'],
            'lot_profit' => ['Lợi nhuận theo lô', 'reports.lot-profit', 'reports_stall'],
            'shrinkage' => ['Hao hụt', 'reports.shrinkage', 'reports_stall'],
            'activity' => ['Nhật ký', 'activity.index', 'activity'],
        ] as $key => [$title,$route,$feature]) {
            if (CrmAccess::canView($user, $feature)) {
                $pages[$key] = [$title, $route];
            }
        }
        if ($user->isOwner()) {
            $pages['settings'] = ['Cài đặt', 'settings.show'];
            $pages['transfers'] = ['Chuyển khoản', 'transfers.index'];
            if (CrmAccess::staffEnabled()) {
                $pages['team'] = ['Nhân viên thương lái', 'team.index'];
            }
        }

        if (! CrmAccess::canView($user, 'reports_hub') && ! CrmAccess::canView($user, 'receipts')) {
            unset($pages['overview_hub']);
        }

        return $pages;
    }

    /** @return list<string> */
    public static function resources(User $user): array
    {
        $resources = array_values(array_intersect(['products', 'suppliers', 'customers', 'receipts', 'sales', 'returns', 'stalls', 'staff', 'payables', 'notifications'], array_keys(self::pages($user))));
        if (CrmAccess::canView($user, 'shifts')) {
            array_push($resources, ...array_keys(self::SHIFT_TASKS));
        }
        $groups = app(TodoService::class)->groupsFor($user);
        foreach (self::RECEIPT_TASKS as $key => [$group]) {
            if (in_array($group, $groups, true)) {
                $resources[] = $key;
            }
        }
        if (CrmAccess::canView($user, 'receipts') || CrmAccess::canView($user, 'shifts')) {
            $resources[] = 'tasks';
        }

        $pages = self::pages($user);
        foreach (AssistantInsights::SECTIONS as $name => [$page]) {
            if (isset($pages[$page]) && ($name !== 'announcements' || CrmAccess::canView($user, 'notifications'))) {
                $resources[] = $name;
            }
        }

        return $resources;
    }

    /** @return array<string,string> */
    public static function menu(User $user): array
    {
        $titles = ['tasks' => 'Việc cần xử lý'];
        foreach (self::RECEIPT_TASKS + self::SHIFT_TASKS as $key => [, $title]) {
            $titles[$key] = $title;
        }
        $pages = self::pages($user);
        $menu = [];
        foreach (self::resources($user) as $key) {
            $menu[$key] = $titles[$key] ?? AssistantInsights::SECTIONS[$key][1] ?? $pages[$key][0];
        }

        return $menu;
    }

    /** @return array{target:string,tools:array<string,string>} */
    public static function links(User $user, int|string $target, string ...$tools): array
    {
        $allowed = [];
        foreach ($tools as $tool) {
            [$title,$feature] = AssistantOperations::TASKS[$tool];
            if ($feature === 'self' || ($feature === 'team' && $user->isOwner() && CrmAccess::staffEnabled()) || CrmAccess::canAct($user, $feature)) {
                $allowed[$tool] = $title;
            }
        }

        return ['target' => (string) $target, 'tools' => $allowed];
    }

    /** @return array{target:string,tools:array<string,string>} */
    public static function receiptLinks(User $user, Receipt $receipt): array
    {
        return self::links($user, $receipt->id, ...match ($receipt->status->value) {
            'draft' => ['receipt_update', 'receipt_send', 'receipt_cancel'],
            'waiting' => ['receipt_receive', 'receipt_update', 'receipt_cancel'],
            'short' => ['receipt_short', 'receipt_prices'],
            'received' => ['receipt_prices', 'receipt_complete'],
            default => []
        });
    }

    /** @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function answer(User $user, string $tool, array $args, ?AssistantBrief $brief = null): array
    {
        $open = $tool === 'open_crm';
        $key = $open ? $args['page'] : $args['resource'];
        $pages = self::pages($user);
        abort_unless($open ? isset($pages[$key]) : in_array($key, self::resources($user), true), 403);
        if (isset(AssistantInsights::SECTIONS[$key])) {
            return AssistantInsights::answer($user, $key, $args, $brief);
        }
        $dated = isset($args['period']);
        if (array_intersect(['period', 'days', 'from', 'to'], array_keys($args)) && (! $dated || ! in_array($key, AssistantInsights::OPTIONAL_PERIOD, true))) {
            SalesReportQuestion::ask('Danh sách này chưa hỗ trợ lọc theo thời gian. Bạn có thể dùng báo cáo theo kỳ nhé.');
        }
        $receiptGroup = self::RECEIPT_TASKS[$key][0] ?? null;
        $shiftGroup = self::SHIFT_TASKS[$key][0] ?? null;
        [$title,$route] = match (true) {
            $key === 'tasks' => ['Việc cần xử lý', 'dashboard'],
            $shiftGroup !== null => [self::SHIFT_TASKS[$key][1], 'shifts.index'],
            $receiptGroup !== null => [self::RECEIPT_TASKS[$key][1], 'receipts.index'],
            default => $pages[$key],
        };
        [$from,$to] = $dated ? ReportPeriod::resolve($args, []) : [null, null];
        if ($from) {
            $title .= ' · '.$from->format('d/m/Y').' – '.$to->format('d/m/Y');
        }
        $start = $from?->utc();
        $end = $to?->addDay()->utc();
        $source = route('crm.'.$route, [], false);
        $rows = [];
        $q = trim($args['query'] ?? '');
        $stall = isset($args['stall']) ? self::stallId($user, $args['stall']) : null;
        $taskList = $receiptGroup !== null || $shiftGroup !== null;
        if (isset($args['stall']) && (! $stall || (! $taskList && ! in_array($key, ['customers', 'receipts', 'sales', 'returns', 'staff', 'payables'], true)))) {
            SalesReportQuestion::ask('Bạn kiểm tra lại vựa cần tìm nhé. Mình chưa áp dụng được bộ lọc này.');
        }
        if ((isset($args['status']) && $key !== 'receipts') || (($key === 'tasks' || $taskList) && $q !== '')) {
            SalesReportQuestion::ask('Bộ lọc này chưa dùng được cho danh sách bạn đang xem.');
        }
        if ($key === 'payables') {
            $rows = self::payables($user, $stall, $q, $brief);
        } elseif ($key === 'notifications') {
            $inbox = $user->notifications()->latest()->limit(20)->get();
            foreach ($inbox as $item) {
                $heading = $item->data['title'] ?? '';
                $body = $item->data['body'] ?? '';
                if (str_contains(VietText::fold($heading.' '.$body), VietText::fold($q))) {
                    $rows[] = [$heading, $body, null, $item->read_at === null ? self::links($user, $item->id, 'read_notification') : null];
                }
            }
            $title = 'Hộp thư · 20 thông báo gần nhất';
        } elseif ($key === 'staff') {
            $staff = CrmAccess::scope(User::query()->where('role', UserRole::StallStaff), $user)
                ->when($stall, fn ($b, $id) => $b->where('stall_id', $id))->with('stall')->orderBy('name')->get();
            foreach ($staff as $person) {
                if (str_contains(VietText::fold($person->name), VietText::fold($q))) {
                    $rows[] = [$person->name.' · '.$person->stall?->code, $person->is_active ? 'Đang làm việc' : 'Đã khóa', null, self::links($user, $person->id, 'staff_update', $person->is_active ? 'staff_lock' : 'staff_unlock')];
                }
            }
        } elseif ($key === 'returns') {
            $returns = CrmAccess::scope(SaleReturn::query(), $user)->when($dated, fn ($b) => $b->where('created_at', '>=', $start)->where('created_at', '<', $end))->when($stall, fn ($b, $id) => $b->where('stall_id', $id))
                ->when($q !== '', fn ($b) => $b->whereHas('sale', fn ($sale) => $sale->where('code', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhereHas('customer', fn ($c) => $c->where('search_name', 'like', '%'.VietText::fold($q).'%'))))
                ->with(['sale', 'stall', 'lines.saleLine.product'])->latest('id')->limit(20)->get();
            foreach ($returns as $return) {
                $rows[] = [$return->sale?->code.' · '.$return->stall->code, number_format($return->total_amount, 0, ',', '.').'đ'."\n".$return->lines->map(fn ($l) => $l->saleLine?->product?->name.' · '.Qty::num($l->base_qty).' '.$l->saleLine?->product?->base_unit)->implode("\n")];
            }
        } elseif ($shiftGroup !== null) {
            $todo = app(TodoService::class);
            $builder = $key === 'shifts_due' ? $todo->dueShifts('close_alert_time', $user) : $todo->unconfirmedShifts($user);
            $shifts = $builder->when($stall, fn ($b, $id) => $b->where('stall_id', $id))->orderBy('work_date')->with('stall')->limit(20)->get();
            foreach ($shifts as $shift) {
                $rows[] = [$shift->label(), $shift->stall->code.' · '.$shift->stall->name, route('crm.shifts.show', $shift, false), self::links($user, $shift->id, $key === 'shifts_due' ? 'shift_close' : 'shift_confirm')];
            }
        } elseif ($key === 'tasks') {
            $counts = app(TodoService::class)->counts($user);
            $pending = [];
            foreach (self::RECEIPT_TASKS + self::SHIFT_TASKS as $resource => [$group, $label]) {
                if (isset($counts[$group])) {
                    if ($counts[$group] > 0) {
                        $pending[] = ['label' => $label, 'tasks_count' => (int) $counts[$group]];
                    }
                    $rows[] = [$label, (string) $counts[$group], null, $counts[$group] > 0 ? ['read' => $resource] : null];
                }
            }
            $brief?->lookup('tasks', $pending);
        } elseif ($key === 'stalls') {
            foreach (CrmAccess::stalls($user) as $s) {
                if (str_contains(VietText::fold($s['code'].' '.$s['name']), VietText::fold($q))) {
                    $rows[] = [$s['code'].' · '.$s['name'], $s['is_active'] ? 'Hoạt động' : 'Đã ngừng', null, self::links($user, $s['id'], 'stall_update', $s['is_active'] ? 'stall_stop' : 'stall_reopen')];
                }
            }
        } elseif ($key === 'products') {
            $products = Product::query()->with('packagings')->where('search_name', 'like', '%'.VietText::fold($q).'%')->latest('id')->limit(20)->get();
            foreach ($products as $p) {
                $packs = $p->packagings->where('is_active', true)->map(fn (ProductPackaging $k): string => $k->label.' ('.Qty::num($k->base_qty).' '.$p->base_unit.')');
                $rows[] = [$p->name, ($p->is_active ? '' : 'Đã ngừng · ').$p->base_unit.' · '.$packs->implode(', '), null, self::links($user, $p->id, 'product_update', $p->is_active ? 'product_stop' : 'product_reopen')];
            }
        } elseif ($key === 'suppliers') {
            $suppliers = Supplier::query()->where('search_name', 'like', '%'.VietText::fold($q).'%')->orWhere('code', $q)->latest('id')->limit(20)->get();
            foreach ($suppliers as $s) {
                $rows[] = [$s->code.' · '.$s->name, $s->is_active ? 'Đang dùng' : 'Đã ngừng', null, self::links($user, $s->id, 'supplier_update', $s->is_active ? 'supplier_stop' : 'supplier_reopen')];
            }
        } elseif ($key === 'customers') {
            $customers = CrmAccess::scope(Customer::query(), $user)->where('search_name', 'like', '%'.VietText::fold($q).'%')
                ->when($stall, fn ($b, $id) => $b->where('stall_id', $id))->with('stall')->latest('id')->limit(20)->get();
            foreach ($customers as $c) {
                $rows[] = [$c->name.' · '.$c->stall->code, $c->is_active ? 'Đang dùng' : 'Đã ngừng', route('crm.customers.show', $c, false), self::links($user, $c->id, 'customer_update')];
            }
        } elseif ($key === 'receipts' || $receiptGroup !== null) {
            $receipts = $receiptGroup !== null ? app(TodoService::class)->receiptQuery($receiptGroup, $user) : CrmAccess::scope(Receipt::query(), $user);
            $items = $receipts->when($dated, fn ($b) => $b->whereDate('receipt_date', '>=', $from?->toDateString())->whereDate('receipt_date', '<=', $to?->toDateString()))->where('code', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->when($stall, fn ($b, $id) => $b->where('stall_id', $id))
                ->when($args['status'] ?? null, fn ($b, $status) => $b->where('status', $status))
                ->with('stall')->latest('id')->limit(20)->get();
            foreach ($items as $item) {
                $rows[] = [$item->code.' · '.$item->stall->code, $item->status->crmLabel(), route('crm.receipts.show', $item, false), self::receiptLinks($user, $item)];
            }
        } else {
            $sales = CrmAccess::scope(Sale::query(), $user)->when($dated, fn ($b) => $b->where('created_at', '>=', $start)->where('created_at', '<', $end))
                ->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('code', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhereHas('customer', fn ($c) => $c->where('search_name', 'like', '%'.VietText::fold($q).'%'))))
                ->when($stall, fn ($b, $id) => $b->where('stall_id', $id))->with(['stall', 'lines.product'])->latest('id')->limit(20)->get();
            foreach ($sales as $sale) {
                $rows[] = [$sale->code.' · '.$sale->stall->code, number_format($sale->total_amount, 0, ',', '.').'đ'."\n".$sale->lines->map(fn ($l) => $l->product?->name.' · '.Qty::num($l->base_qty).' '.$l->product?->base_unit)->implode("\n"), route('crm.sales.index', ['q' => $sale->code], false)];
            }
        }

        return ['kind' => 'lookup', 'resource' => $key, 'title' => $title, 'source' => $source, 'rows' => array_slice($rows, 0, 20), 'open' => false];
    }

    /** @return list<array{string,string,string}> */
    private static function payables(User $user, ?int $stall, string $query, ?AssistantBrief $brief): array
    {
        abort_unless(CrmAccess::canView($user, 'payables'), 403);
        $suppliers = Supplier::query()->when($query !== '', fn ($b) => $b->where('search_name', 'like', '%'.VietText::fold($query).'%')->orWhere('code', $query))->get()->keyBy('id');
        $pending = CrmAccess::scope(app(PayableService::class)->query(), $user, 'receipts.stall_id')
            ->when($stall, fn ($b, $id) => $b->where('receipts.stall_id', $id))
            ->whereIn('lots.supplier_id', $suppliers->modelKeys())->whereNull('sp.id')->get()->groupBy('supplier_id');
        $rows = [];
        $facts = [];
        foreach ($pending as $id => $items) {
            $ready = $items->filter(fn (\stdClass $r): bool => (int) $r->missing_cost === 0);
            $amount = (int) round((float) $ready->sum('amount'));
            $missing = $items->count() - $ready->count();
            $description = $ready->isEmpty() ? 'Chưa có giá vốn' : number_format($amount, 0, ',', '.').'đ';
            if ($missing > 0) {
                $description .= ' · Còn '.$missing.' phiếu thiếu giá vốn chưa tính';
            }
            if ($brief && count($facts) < 4) {
                $facts[] = ['label' => $suppliers->get($id)->name, 'payable' => $ready->isEmpty() ? null : $amount, 'missing_prices' => $missing];
            }
            $rows[] = [$suppliers->get($id)->name, $description, route('crm.payables.index', array_filter(['supplier_id' => $id, 'stall_id' => $stall]), false)];
        }

        $brief?->lookup('payables', $facts);

        return $rows;
    }

    public static function stallId(User $user, string $name): ?int
    {
        $matches = [];
        foreach (CrmAccess::stalls($user) as $s) {
            $code = VietText::fold($s['code']);
            if ($s['is_active'] && in_array(VietText::fold($name), [$code, 'vua '.$code, 'sap '.$code, VietText::fold($s['name'])], true)) {
                $matches[] = $s['id'];
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }
}
