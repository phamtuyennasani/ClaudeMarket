<?php

namespace App\Services\Crm;

use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\Supplier;
use App\Models\User;
use App\Support\NameMatch;
use App\Support\Qty;
use App\Support\VietText;

final class AssistantDirectory
{
    /** Các nhóm dùng chung bộ lọc và phân quyền với số đếm ở thanh bên. */
    private const RECEIPT_TASKS = [
        'receipts_waiting' => ['waiting', 'Phiếu chờ nhận hàng'],
        'receipts_short' => ['short', 'Phiếu nhận thiếu hàng'],
        'receipts_over' => ['over', 'Phiếu nhận dư hàng'],
        'receipts_overdue' => ['bao_overdue', 'Phiếu quá hạn báo giá'],
        'receipts_missing_cost' => ['missing_cost', 'Phiếu thiếu giá vốn'],
    ];

    // Ca đang mở chưa chắc đã đến hạn chốt, nên không cộng vào nhóm việc cần xử lý.
    private const SHIFT_LISTS = [
        'shifts_open' => [null, 'Ca đang mở'],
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
            array_push($resources, ...array_keys(self::SHIFT_LISTS));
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
        foreach (self::RECEIPT_TASKS + self::SHIFT_LISTS as $key => [, $title]) {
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

    /**
     * Đếm tất cả ca khớp bộ lọc trước khi giới hạn phần chi tiết trong chat.
     *
     * @param  key-of<self::SHIFT_LISTS>  $key
     * @param  array<string,mixed>  $args
     * @return array<string,mixed>
     */
    private static function shifts(User $user, string $key, array $args): array
    {
        $query = trim($args['query'] ?? '');
        if (isset($args['status']) || ($query !== '' && isset($args['stall']))) {
            SalesReportQuestion::ask('Bạn chọn một vựa, loại ca hoặc ngày bán để mình lọc danh sách ca nhé.');
        }
        $name = trim($args['stall'] ?? $query);
        $stall = $name !== '' ? self::stallId($user, $name) : null;
        if ($name !== '' && ! $stall) {
            SalesReportQuestion::ask('Mình chưa xác định được vựa cần xem ca. Bạn kiểm tra lại tên hoặc mã vựa nhé.');
        }
        $slot = ($args['slot'] ?? 'all') === 'all' ? null : ShiftSlot::from($args['slot']);
        [$from, $to] = isset($args['period']) ? ReportPeriod::resolve($args, []) : [null, null];

        // Cùng phạm vi với summary.open_count của trang Ca và chốt ca, kể cả ca cũ chưa có đơn.
        [$builder, $state] = match ($key) {
            'shifts_open' => [CrmAccess::scope(Shift::query(), $user)->where('status', ShiftStatus::Open), 'đang mở'],
            'shifts_due' => [app(TodoService::class)->dueShifts('close_alert_time', $user), 'đến hạn mà chưa chốt'],
            'shifts_pending' => [app(TodoService::class)->unconfirmedShifts($user), 'đã chốt và đang chờ xác nhận'],
        };
        $builder->when($stall, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($slot, fn ($b) => $b->where('slot', $slot))
            ->when($from, fn ($b) => $b->whereDate('work_date', '>=', $from->toDateString()))
            ->when($to, fn ($b) => $b->whereDate('work_date', '<=', $to->toDateString()));
        $count = (clone $builder)->count();
        $shifts = $builder->orderBy('work_date')->orderBy('stall_id')->orderBy('id')->with('stall')->limit(20)->get();
        $rows = [];
        foreach ($shifts as $shift) {
            $rows[] = [
                $shift->label(), $shift->stall->code.' · '.$shift->stall->name,
                route('crm.shifts.show', $shift, false),
                self::links($user, $shift->id, $key === 'shifts_pending' ? 'shift_confirm' : 'shift_close'),
            ];
        }
        $days = $from ? $from->format('d/m/Y').($from->eq($to) ? '' : ' – '.$to->format('d/m/Y')) : null;
        $scope = implode(' · ', array_filter([$name, $slot?->label(), $days]));

        return [
            'kind' => 'lookup', 'resource' => $key, 'open' => false,
            'title' => self::SHIFT_LISTS[$key][1].($scope ? ' · '.$scope : ''),
            'scope' => $scope, 'count' => $count, 'rows' => $rows,
            'message' => $count ? "Hiện có {$count} ca {$state}." : "Hiện không có ca nào {$state}.",
            'source' => route('crm.shifts.index', array_filter([
                'status' => $key === 'shifts_pending' ? 'pending' : 'open',
                'stall_id' => $stall, 'slot' => $slot?->value,
                'from' => $from?->toDateString(), 'to' => $to?->toDateString(),
            ]), false),
        ];
    }

    /**
     * @param  array<string,mixed>  $args
     * @return array<string,mixed>
     */
    public static function lookup(User $user, array $args, AssistantConversation $conversation, ?AssistantBrief $brief = null): array
    {
        if (($args['mode'] ?? '') === 'refine') {
            $old = $conversation->filters['lookup'] ?? [];
            if (! $old || $old['resource'] !== $args['resource']) {
                SalesReportQuestion::ask('Mình chưa có danh sách này để lọc tiếp. Bạn nói rõ phạm vi cần xem nhé.');
            }
            if (isset($args['period'])) {
                unset($old['period'],$old['from'],$old['to'],$old['days']);
            }
            if (isset($args['stall']) && isset(self::SHIFT_LISTS[$args['resource']])) {
                unset($old['query']);
            }
            $args += $old;
        }
        unset($args['mode']);
        if (($args['stall'] ?? null) === 'all') {
            unset($args['stall']);
        }
        $answer = self::answer($user, 'crm_lookup', $args, $brief);

        return $answer + ['context' => $conversation->reportContext(['lookup' => $args])];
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
        $shiftList = isset(self::SHIFT_LISTS[$key]);
        if (isset($args['slot']) && ! $shiftList) {
            SalesReportQuestion::ask('Bạn chọn loại ca khi xem ca đang mở, ca đến hạn hoặc ca chờ xác nhận nhé.');
        }
        if (isset(AssistantInsights::SECTIONS[$key])) {
            return AssistantInsights::answer($user, $key, $args, $brief);
        }
        $dated = isset($args['period']);
        if (array_intersect(['period', 'days', 'from', 'to'], array_keys($args)) && (! $dated || ! in_array($key, AssistantInsights::OPTIONAL_PERIOD, true))) {
            SalesReportQuestion::ask('Danh sách này chưa hỗ trợ lọc theo thời gian. Bạn có thể dùng báo cáo theo kỳ nhé.');
        }
        if ($shiftList) {
            return self::shifts($user, $key, $args);
        }
        $receiptGroup = self::RECEIPT_TASKS[$key][0] ?? null;
        [$title,$route] = match (true) {
            $key === 'tasks' => ['Việc cần xử lý', 'dashboard'],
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
        if (isset($args['stall']) && (! $stall || ($receiptGroup === null && ! in_array($key, ['customers', 'receipts', 'sales', 'returns', 'staff', 'payables'], true)))) {
            SalesReportQuestion::ask('Bạn kiểm tra lại vựa cần tìm nhé. Mình chưa áp dụng được bộ lọc này.');
        }
        if ((isset($args['status']) && $key !== 'receipts') || (($key === 'tasks' || $receiptGroup !== null) && $q !== '')) {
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
        } elseif ($key === 'tasks') {
            $counts = app(TodoService::class)->counts($user);
            $pending = [];
            foreach (self::RECEIPT_TASKS + self::SHIFT_LISTS as $resource => [$group, $label]) {
                if ($group !== null && isset($counts[$group])) {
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
            // "su su" lấy mọi mặt hàng có trọn cụm đó, "susu" gõ liền hoặc sai một ký tự vẫn ra. Không khớp cách nào mới tìm theo chuỗi con.
            $near = $q === '' ? [] : AssistantNames::catalog($q);
            $found = Product::query()->when($near, fn ($b) => $b->whereKey($near), fn ($b) => $b->where('search_name', 'like', '%'.addcslashes(VietText::fold($q), '%_\\').'%'));
            // Số đếm tính trên toàn bộ kết quả, không phải 20 dòng được hiện.
            $count = (clone $found)->count();
            $stopped = (clone $found)->where('is_active', false)->count();
            $extra = ['count' => $count, 'message' => ($q === '' ? 'Danh mục có '.$count.' sản phẩm' : 'Có '.$count.' sản phẩm khớp tên “'.$q.'”')
                .($stopped ? ', trong đó '.$stopped.' đã ngừng bán' : '').'.'.($count > 20 ? ' Mình hiện 20 sản phẩm đầu theo tên.' : '')];
            $products = $found->with('packagings')->orderBy('name')->limit(20)->get();
            foreach ($products as $p) {
                $packs = $p->packagings->where('is_active', true)->map(fn (ProductPackaging $k): string => $k->label.' ('.Qty::num($k->base_qty).' '.$p->base_unit.')');
                $rows[] = [$p->name, ($p->is_active ? '' : 'Đã ngừng · ').$p->base_unit.' · '.$packs->implode(', '), null, self::links($user, $p->id, 'product_update', $p->is_active ? 'product_stop' : 'product_reopen')];
            }
        } elseif ($key === 'suppliers') {
            $suppliers = Supplier::query()->where('search_name', 'like', '%'.VietText::fold($q).'%')->orWhere('code', $q)
                ->when($q !== '', fn ($b) => $b->orWhereIn('id', AssistantNames::suppliers($q)['ids']))->latest('id')->limit(20)->get();
            foreach ($suppliers as $s) {
                $rows[] = [$s->code.' · '.$s->name, $s->is_active ? 'Đang dùng' : 'Đã ngừng', null, self::links($user, $s->id, 'supplier_update', $s->is_active ? 'supplier_stop' : 'supplier_reopen')];
            }
        } elseif ($key === 'customers') {
            // Giữ cách tìm chứa chuỗi, thêm các tên khớp sau khi bỏ từ xưng hô hoặc sai một ký tự.
            [$q, $place] = AssistantNames::labelled($user, $q);
            $stall ??= $place;
            $near = $q !== '' ? AssistantNames::customers($user, $stall, $q)['ids'] : [];
            $customers = CrmAccess::scope(Customer::query(), $user)
                ->where(fn ($b) => $b->where('search_name', 'like', '%'.VietText::fold($q).'%')->orWhereIn('id', $near))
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

        return ['kind' => 'lookup', 'resource' => $key, 'title' => $title, 'source' => $source, 'rows' => array_slice($rows, 0, 20), 'open' => false] + ($extra ?? []);
    }

    /** @return list<array{string,string,string}> */
    private static function payables(User $user, ?int $stall, string $query, ?AssistantBrief $brief): array
    {
        abort_unless(CrmAccess::canView($user, 'payables'), 403);
        $suppliers = Supplier::query()->when($query !== '', fn ($b) => $b->where('search_name', 'like', '%'.VietText::fold($query).'%')->orWhere('code', $query)
            ->orWhereIn('id', AssistantNames::suppliers($query)['ids']))->get()->keyBy('id');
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
        $places = [];
        foreach (CrmAccess::stalls($user) as $s) {
            if ($s['is_active']) {
                $places[$s['id']] = [$s['code'], $s['name']];
            }
        }
        $matches = NameMatch::places($name, $places);

        return count($matches) === 1 ? $matches[0] : null;
    }
}
