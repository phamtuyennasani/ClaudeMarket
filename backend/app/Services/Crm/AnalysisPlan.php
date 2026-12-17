<?php

namespace App\Services\Crm;

use App\Models\User;
use Carbon\CarbonImmutable;

/** Các chiều và chỉ số hữu hạn. Không dùng tên cột do AI cấp để tạo SQL. */
final readonly class AnalysisPlan
{
    public const CALENDAR = ['period', 'from', 'to', 'days', 'compare', 'compare_from', 'compare_to'];

    public const STOCK = ['stock_qty', 'days_left', 'reorder_qty'];

    public const COMPARE = ['previous', 'change', 'growth_pct'];

    public const LABELS = [
        'stock_qty' => 'Tồn hiện tại', 'days_left' => 'Đủ bán', 'reorder_qty' => 'Nên nhập thêm',
        'debt_balance' => 'Dư nợ hiện tại', 'previous' => 'Kỳ đối chiếu', 'change' => 'Chênh lệch', 'growth_pct' => 'Thay đổi',
    ] + SalesReportQuestion::METRICS;

    public const GROUPS = [
        'product' => 'Theo sản phẩm', 'customer' => 'Theo khách hàng', 'stall' => 'Theo vựa',
        'slot' => 'Theo loại ca', 'summary' => 'Tổng hợp bán hàng', 'day' => 'Theo ngày',
    ];

    /**
     * @param  array<string,mixed>  $args
     * @param  list<string>  $columns
     */
    private function __construct(
        public array $args,
        public SalesReportQuestion $query,
        public ?CarbonImmutable $compareFrom,
        public ?CarbonImmutable $compareTo,
        public array $columns,
        public string $sort,
        public int $days,
    ) {}

    /**
     * @param  array<string,mixed>  $request
     * @param  array<string,mixed>  $previous
     */
    public static function make(User $user, array $request, array $previous): self
    {
        $args = $request;
        if ($request['mode'] === 'refine') {
            $old = $previous['analysis'] ?? self::fromReport($user, $previous);
            if (! $old) {
                SalesReportQuestion::ask('Bạn muốn phân tích theo sản phẩm, khách hàng, vựa hay theo ngày? Cho mình cả kỳ cần xem nhé.');
            }
            if (isset($args['period']) || isset($args['from']) || isset($args['to'])) {
                unset($old['period'], $old['from'], $old['to'], $old['days']);
            }
            if (isset($args['compare'])) {
                unset($old['compare_from'], $old['compare_to']);
            }
            if (isset($args['metrics'])) {
                unset($old['sort']);
            }
            if (isset($args['group']) && $args['group'] !== ($old['group'] ?? null)) {
                unset($old['sort'], $old['limit'], $old['order']);
            }
            $args += $old;
        }
        $group = $args['group'] ?? null;
        if (! isset(self::GROUPS[$group]) || empty($args['metrics'])) {
            SalesReportQuestion::ask('Bạn muốn xem chỉ số nào và chia theo sản phẩm, khách, vựa hay thời gian?');
        }
        if (isset($args['product']) && $group !== 'product' || isset($args['unit']) && $group !== 'product'
            || isset($args['customer']) && $group !== 'customer') {
            SalesReportQuestion::ask('Bộ lọc và nhóm dữ liệu chưa khớp. Bạn muốn xem riêng theo khách hay theo mặt hàng?');
        }

        $primary = $args['metrics'][0];
        $sort = $args['sort'] ?? $primary;
        $compare = $args['compare'] ?? 'none';
        $columns = array_unique([...$args['metrics'], $sort, ...array_column($args['conditions'] ?? [], 'field')]);
        if (isset($args['target_days'])) {
            $columns[] = 'reorder_qty';
        }
        if (in_array('reorder_qty', $columns, true) && ! isset($args['target_days'])) {
            SalesReportQuestion::ask('Bạn muốn nhập thêm để đủ bán trong bao nhiêu ngày?');
        }
        if (array_intersect(self::STOCK, $columns)) {
            abort_unless(CrmAccess::canView($user, 'stock'), 403);
            if ($group !== 'product') {
                SalesReportQuestion::ask('Bạn chọn nhóm sản phẩm để đối chiếu tồn kho với lượng bán nhé.');
            }
            if (array_intersect(['reorder_qty', 'days_left'], $columns)) {
                array_push($columns, 'base_qty', 'stock_qty', 'days_left');
            }
        }
        if (in_array('debt_balance', $columns, true)) {
            abort_unless(CrmAccess::canView($user, 'customers'), 403);
        }

        $allowed = match ($group) {
            'product' => ['base_qty', 'orders_count', 'revenue', 'profit', ...self::STOCK],
            'customer' => ['orders_count', 'revenue', 'new_debt', 'debt_balance'],
            default => array_diff(array_keys(SalesReportQuestion::METRICS), ['base_qty']),
        };
        if (array_diff($columns, $allowed, self::COMPARE)) {
            SalesReportQuestion::ask('Có chỉ số không áp dụng được cho nhóm này. Bạn tách riêng từng nhóm giúp mình nhé.');
        }
        if ($compare === 'none' && array_intersect(self::COMPARE, $columns)) {
            SalesReportQuestion::ask('Mình cần hai kỳ để tính chênh lệch. Bạn muốn đối chiếu với khoảng ngày nào?');
        }
        if ($compare !== 'range' && (isset($args['compare_from']) || isset($args['compare_to']))) {
            ReportTools::invalid();
        }
        // Tái sử dụng cách giải quyết ngày bán, mã vựa, loại ca và quyền như báo cáo CRM.
        $tool = array_search($group, ReportTools::GROUPS, true);
        if ($tool === false) {
            ReportTools::invalid();
        }
        $query = SalesReportQuestion::fromTool($user, $tool, ['mode' => 'new', 'metric' => 'revenue'] + $args, []);
        $days = (int) $query->from->diffInDays($query->to) + 1;
        $from = $to = null;
        if ($compare !== 'none') {
            if (in_array($primary, [...self::STOCK, 'debt_balance'], true)) {
                SalesReportQuestion::ask('Mình chỉ có tồn kho và dư nợ hiện tại. Bạn muốn so sánh lượng bán hay doanh thu giữa hai kỳ?');
            }
            [$from, $to] = match ($compare) {
                'previous_period' => [$query->from->subDays($days), $query->from->subDay()],
                'range' => ReportPeriod::resolve(['period' => 'range', 'from' => $args['compare_from'] ?? '', 'to' => $args['compare_to'] ?? ''], []),
                'last_month', 'last_week' => ReportPeriod::resolve(['period' => $compare], []),
                default => ReportTools::invalid(),
            };
            if ($from->year < 1000 || $from->equalTo($query->from) && $to->equalTo($query->to)) {
                SalesReportQuestion::ask('Hai kỳ cần khác nhau. Bạn chọn lại khoảng ngày đối chiếu giúp mình nhé.');
            }
            if ($group === 'day' && $days !== (int) $from->diffInDays($to) + 1) {
                SalesReportQuestion::ask('Để so sánh từng ngày tương ứng, bạn chọn hai khoảng có cùng số ngày nhé.');
            }
            $columns = [$primary, ...self::COMPARE, ...$columns];
        }

        return new self($args, $query, $from, $to, array_values(array_unique($columns)), $sort, $days);
    }

    public function primary(): string
    {
        return $this->args['metrics'][0];
    }

    /**
     * Cho phép câu hỏi nối tiếp chuyển từ một báo cáo bán hàng sang phân tích nhiều nguồn.
     *
     * @param  array<string,mixed>  $previous
     * @return array<string,mixed>|null
     */
    public static function fromReport(User $user, array $previous): ?array
    {
        if (! isset(self::GROUPS[$previous['group'] ?? ''], $previous['metric'], $previous['from'], $previous['to'])) {
            return null;
        }
        $args = ['group' => $previous['group'], 'metrics' => [$previous['metric']]] + ($previous['report_period'] ?? [
            'period' => 'range', 'from' => $previous['from'], 'to' => $previous['to'],
        ]);
        foreach (['slot', 'limit', 'unit', 'customer', 'product'] as $key) {
            if (isset($previous[$key])) {
                $args[$key] = $previous[$key];
            }
        }
        if ($previous['ranked']) {
            $args['order'] = $previous['ascending'] ? 'asc' : 'desc';
        }
        if (isset($previous['stall_id'])) {
            $args['stall'] = array_column(CrmAccess::stalls($user), 'code', 'id')[$previous['stall_id']] ??
                SalesReportQuestion::ask('Vựa này nằm ngoài phạm vi bạn được xem.');
        }

        return $args;
    }

    /** @param array<string,mixed> $row */
    public function matches(array $row): bool
    {
        foreach ($this->args['conditions'] ?? [] as $condition) {
            $value = $row[$condition['field']] ?? null;
            $threshold = $condition['value'];
            if ($value === null || ! match ($condition['op']) {
                'gt' => $value > $threshold,
                'gte' => $value >= $threshold,
                'lt' => $value < $threshold,
                'lte' => $value <= $threshold,
                'eq' => $value == $threshold,
                default => false,
            }) {
                return false;
            }
        }

        return true;
    }
}
