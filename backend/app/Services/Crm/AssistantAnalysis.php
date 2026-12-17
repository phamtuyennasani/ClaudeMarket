<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\User;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;

/** Tính và so sánh tại CRM, không đưa kết quả truy vấn vào ngữ cảnh gửi cho AI. */
final class AssistantAnalysis
{
    public function __construct(private readonly AssistantDataset $data) {}

    /**
     * @param  array<string,mixed>  $args
     * @param  array<string,mixed>|null  $investigationCalendar  Kỳ gốc để có thể lưu bộ lọc tương đối sau khi khoá ngày truy vấn.
     * @return array<string,mixed>
     */
    public function answer(User $user, array $args, AssistantConversation $conversation, ?array $investigationCalendar = null): array
    {
        $investigate = $investigationCalendar !== null;
        $plan = AnalysisPlan::make($user, $args, $conversation->filters);
        $q = $plan->query;
        [$rows, $total, $warnings, $sources] = $this->calculate($user, $plan, $investigate);
        $products = $q->group === 'product' ? array_keys($rows) : [];
        $columns = [];
        foreach ($plan->columns as $field) {
            $columns[] = ['key' => $field, 'label' => AnalysisPlan::LABELS[$field], 'format' => self::format($plan, $field)];
        }
        $filters = ['from' => $q->from->toDateString(), 'to' => $q->to->toDateString(), 'stall_id' => $q->stallId, 'slot' => $q->slot?->value];

        $answer = [
            'kind' => 'analysis', 'title' => AnalysisPlan::GROUPS[$q->group], 'group' => $q->group,
            'scope' => $q->scope, 'slot' => $q->slot?->label() ?? 'Tất cả ca',
            'from' => $filters['from'], 'to' => $filters['to'], 'days' => $plan->days,
            'compare_from' => $plan->compareFrom?->toDateString(), 'compare_to' => $plan->compareTo?->toDateString(),
            'target_days' => $plan->args['target_days'] ?? null,
            'as_of' => MarketTime::now()->format('H:i d/m/Y'),
            'source' => route('crm.reports.stall-revenue', array_filter($filters), false),
            'sources' => $sources, 'columns' => $columns, 'conditions' => $plan->args['conditions'] ?? [],
            'sort' => $plan->sort, 'ascending' => $q->ascending, 'total' => $total,
            'rows' => array_values(array_map(static fn (array $row) => [
                'label' => $row['label'], 'unit' => $row['unit'] ?? null,
                'values' => array_intersect_key($row, array_flip($plan->columns)),
            ], $rows)),
            'warnings' => array_values(array_unique($warnings)),
            'can_restock' => $products && $q->stallId && CrmAccess::canView($user, 'stock') && CrmAccess::canAct($user, 'receipts'),
            'context' => $conversation->reportContext([
                'analysis' => $plan->args, 'report_calendar' => $investigationCalendar, 'product_ids' => $products, 'stall_id' => $q->stallId,
                'analysis_from' => $filters['from'], 'analysis_to' => $filters['to'],
            ]),
        ];
        if ($answer['can_restock'] && ! isset($plan->args['target_days']) && $user->isOwner()) {
            $days = AssistantBusinessMemory::profile($user)['restock_days']['value'] ?? null;
            if ($days !== null) {
                $answer['suggested_days'] = (int) $days;
            }
        }
        if ($investigate) {
            // Dữ liệu trung gian chỉ dùng trên máy chủ, không trả cho trình duyệt hay nhà cung cấp.
            $answer['_evidence'] = array_map(static fn (array $row) => $row['_previous'], $rows);
            $answer['_stall'] = $q->stallId;
        }

        return $answer;
    }

    private static function format(AnalysisPlan $plan, string $field): string
    {
        return match (in_array($field, ['previous', 'change'], true) ? $plan->primary() : $field) {
            'days_left' => 'days', 'growth_pct' => 'percent', 'orders_count' => 'count',
            'stock_qty', 'base_qty', 'reorder_qty' => 'quantity',
            default => 'money',
        };
    }

    /** @return array{array<int|string,array<string,mixed>>,int,list<string>,list<string>} */
    private function calculate(User $user, AnalysisPlan $plan, bool $investigate = false): array
    {
        $q = $plan->query;
        [$current, $open] = $this->data->sales($user, $plan, $q->from, $q->to);
        $sources = ['Bán hàng'];
        $warnings = $before = $snapshot = [];
        if ($plan->compareFrom && $plan->compareTo) {
            [$before, $priorOpen] = $this->data->sales($user, $plan, $plan->compareFrom, $plan->compareTo);
            $open += $priorOpen;
            $sources[] = 'Kỳ đối chiếu';
            $previousDays = (int) $plan->compareFrom->diffInDays($plan->compareTo) + 1;
            if ($previousDays !== $plan->days) {
                $warnings[] = "Đang so tổng của $plan->days ngày với $previousDays ngày. Hai kỳ dài khác nhau.";
            }
        }
        if ($open) {
            $warnings[] = 'Có ca đang mở, số liệu có thể thay đổi.';
        }
        if (array_intersect($plan->columns, AnalysisPlan::STOCK)) {
            $snapshot = $this->data->stock($user, $q);
            $sources[] = 'Tồn kho';
        } elseif (in_array('debt_balance', $plan->columns, true)) {
            $snapshot = $this->data->debts($user, $q);
            $sources[] = 'Sổ nợ khách';
        }
        $items = $current + $before;
        if (in_array($plan->primary(), ['stock_qty', 'debt_balance'], true)
            || in_array('base_qty', array_column($plan->args['conditions'] ?? [], 'field'), true)) {
            $items += $snapshot;
        }
        if (($q->product !== null || $q->customer !== null) && count($items) > 1) {
            SalesReportQuestion::ask('Có nhiều kết quả trùng tên. Bạn cho mình thêm mã vựa hoặc đơn vị gốc nhé.');
        }

        $groups = [];
        $primary = $plan->primary();
        $quantity = self::format($plan, $plan->sort) === 'quantity';
        $total = 0;
        $missingRatio = $missingProfit = false;
        foreach ($items as $id => $item) {
            $row = ($current[$id] ?? []) + ($snapshot[$id] ?? []) + ['label' => $item['label'], 'unit' => $item['unit'] ?? null]
                + array_fill_keys(array_keys(SalesReportQuestion::METRICS), 0) + ['stock_qty' => 0, 'debt_balance' => null];
            if ($plan->compareFrom) {
                if ($investigate) {
                    $row['_previous'] = array_intersect_key($before[$id] ?? [], SalesReportQuestion::METRICS);
                }
                $prior = isset($before[$id]) ? $before[$id][$primary] : 0;
                $row['previous'] = $prior;
                $row['change'] = $prior !== null && $row[$primary] !== null ? $row[$primary] - $prior : null;
                if ($primary === 'base_qty' && $row['change'] !== null) {
                    $row['change'] = Qty::num(Qty::milli($row[$primary]) - Qty::milli($prior));
                }
                $row['growth_pct'] = $prior > 0 && $row['change'] !== null ? $row['change'] * 100 / $prior : null;
                $missingRatio = $missingRatio || ($prior !== null && $prior <= 0);
                if ($q->group === 'day') {
                    $row['label'] .= ' ↔ '.$before[$id]['label'];
                }
            }
            if (in_array('days_left', $plan->columns, true)) {
                $sold = Qty::milli($row['base_qty']);
                $stock = Qty::milli($row['stock_qty']);
                $row['days_left'] = $sold > 0 ? $stock * $plan->days / $sold : null;
                if (isset($plan->args['target_days'])) {
                    $needed = intdiv(max(0, $sold) * $plan->args['target_days'] + $plan->days - 1, $plan->days);
                    $row['reorder_qty'] = $sold > 0 ? Qty::num(max(0, $needed - $stock)) : null;
                }
            }
            if ($row['profit'] === null && array_intersect($plan->columns, ['profit', 'net_profit'])
                || in_array($primary, ['profit', 'net_profit'], true) && $plan->compareFrom && $row['previous'] === null) {
                $missingProfit = true;
            }
            if (! $plan->matches($row)) {
                continue;
            }
            $groups[$quantity ? mb_strtolower($row['unit']) : ''][$id] = $row;
            $total++;
        }
        if ($missingRatio) {
            $warnings[] = 'Không tính % thay đổi khi kỳ đối chiếu bằng 0 hoặc âm.';
        }
        if ($missingProfit) {
            $warnings[] = 'Mình để trống lợi nhuận khi thiếu giá cho lái.';
        }
        if (count($groups) > 1) {
            $warnings[] = 'Mình xếp hạng riêng theo từng đơn vị gốc.';
        }
        $visible = [];
        ksort($groups);
        foreach ($groups as $group) {
            if ($q->group !== 'day' || $q->ranked || isset($plan->args['sort'])) {
                uasort($group, static function (array $a, array $b) use ($plan, $q): int {
                    $x = $a[$plan->sort];
                    $y = $b[$plan->sort];
                    if ($x === null || $y === null) {
                        return ($x === null) <=> ($y === null);
                    }

                    return ($q->ascending ? $x <=> $y : $y <=> $x) ?: strcmp($a['label'], $b['label']);
                });
            }
            $visible += array_slice($group, 0, min($q->limit ?? 100, 100 - count($visible)), true);
        }

        return [$visible, $total, $warnings, $sources];
    }

    /** @return array<string,mixed> */
    public function restock(User $user, int $days, AssistantConversation $conversation): array
    {
        AssistantTools::authorize($user, 'receipt_create');
        abort_unless(CrmAccess::canView($user, 'stock'), 403);
        $old = $conversation->filters;
        if (($old['group'] ?? '') === 'product' && ! empty($old['positions'])) {
            $old['product_ids'] = array_merge(...array_values($old['positions']));
            $old['analysis_from'] = $old['from'];
            $old['analysis_to'] = $old['to'];
        }
        if (($old['analysis']['group'] ?? $old['group'] ?? null) !== 'product' || empty($old['product_ids'])) {
            SalesReportQuestion::ask('Bạn phân tích lượng bán theo sản phẩm trước để mình biết cần nhập mặt hàng nào nhé.');
        }
        if (! $old['stall_id']) {
            SalesReportQuestion::ask('Mình cần tính riêng cho một vựa. Bạn muốn lọc lại kết quả vừa rồi cho vựa nào?');
        }
        $stall = array_column(CrmAccess::stalls($user), null, 'id')[$old['stall_id']] ?? null;
        if (! $stall || ! $stall['is_active']) {
            SalesReportQuestion::ask('Vựa nhận không còn hoạt động hoặc nằm ngoài phạm vi của bạn. Bạn chọn lại vựa nhé.');
        }
        $plan = AnalysisPlan::make($user, ['mode' => 'refine', 'target_days' => $days], $old);
        $q = $plan->query;
        if ($q->stallId !== $old['stall_id'] || $q->from->toDateString() !== $old['analysis_from'] || $q->to->toDateString() !== $old['analysis_to']) {
            SalesReportQuestion::ask('Vựa hoặc kỳ bán đã thay đổi. Bạn cho mình chạy lại phân tích trước nhé.');
        }
        [$rows] = $this->calculate($user, $plan);
        if (array_diff_key($rows, array_flip($old['product_ids'])) || array_diff($old['product_ids'], array_keys($rows))) {
            SalesReportQuestion::ask('Danh sách hàng đã thay đổi. Bạn xem lại phân tích mới nhất rồi hãy lập phiếu nhé.');
        }
        $products = Product::query()->whereKey(array_keys($rows))->where('is_active', true)->with('packagings')->get()->keyBy('id');
        $lines = [];
        foreach ($rows as $id => $row) {
            if ($row['reorder_qty'] <= 0) {
                continue;
            }
            $product = $products->get($id);
            if (! $product || $product->name !== $row['label']) {
                SalesReportQuestion::ask('Có mặt hàng đã ngừng bán hoặc thay đổi. Bạn kiểm tra lại danh mục trước nhé.');
            }
            $packs = $product->packagings->where('is_active', true);
            $base = $packs->where('base_qty', Qty::SCALE);
            $pack = $base->count() === 1 ? $base->first() : null;
            if (! $pack || $packs->filter(fn ($p) => in_array(VietText::fold($pack->label), [VietText::fold($p->label), VietText::fold($p->unit_name)], true))->count() !== 1) {
                SalesReportQuestion::ask("Mình chưa xác định được quy cách tương ứng 1 $product->base_unit cho $product->name. Bạn kiểm tra quy cách trước nhé.");
            }
            $lines[] = [
                'product' => $product->name, 'packaging' => $pack->label, 'quantity' => $row['reorder_qty'],
                'source' => "Bán {$row['base_qty']} trong $plan->days ngày · còn {$row['stock_qty']} $product->base_unit",
            ];
        }
        if (! $lines) {
            return [
                'kind' => 'chat', 'context' => $conversation->reportContext($old),
                'message' => "Mình chưa thấy mặt hàng nào cần nhập thêm cho $days ngày theo lượng bán vừa rồi.",
            ];
        }

        return [
            'kind' => 'draft', 'tool' => 'receipt_create', 'context' => $conversation->reportContext($old),
            'fields' => [
                'stall' => $stall['code'], 'lines' => $lines,
                'warnings' => "Dự tính đủ bán $days ngày theo lượng bán trung bình và tồn hiện tại. Bạn kiểm tra lại lượng nhập, quy cách, nhà vườn và ngày nhập nhé.",
            ],
        ];
    }
}
