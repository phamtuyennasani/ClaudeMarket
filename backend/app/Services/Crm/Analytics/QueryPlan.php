<?php

namespace App\Services\Crm\Analytics;

use App\Models\User;
use App\Services\Crm\AssistantDirectory;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\ReportPeriod;
use App\Services\Crm\ReportTools;
use App\Services\Crm\SalesReportQuestion;

/** Kế hoạch chỉ chứa tên nghiệp vụ trong từ điển. Không nhận tên cột, bảng hoặc biểu thức SQL. */
final readonly class QueryPlan
{
    public const DATES = ['period', 'from', 'to', 'days'];

    /**
     * @param  array<string,mixed>  $args
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function __construct(
        public string $dataset,
        public array $args,
        public array $metrics,
        public array $dimensions,
        public ?int $stallId,
        public ?string $from,
        public ?string $to,
    ) {}

    /**
     * @param  array<string,mixed>  $args
     * @param  array<string,mixed>  $previous
     * @param  array<string,mixed>  $page
     */
    public static function make(User $user, array $args, array $previous, array $page): self
    {
        $refine = ($args['mode'] ?? '') === 'refine';
        if ($refine) {
            $old = $previous['analytics'] ?? self::fromLookup($previous['lookup'] ?? []);
            if (! $old || (isset($args['dataset']) && $old['dataset'] !== $args['dataset'])) {
                SalesReportQuestion::ask('Mình chưa có bộ lọc phù hợp. Bạn nói rõ mục cần thống kê nhé.');
            }
            if (isset($args['metrics'])) {
                unset($old['sort_by'], $old['having']);
            }
            if (array_intersect(self::DATES, array_keys($args)) || ! empty($args['all_dates'])) {
                $old = array_diff_key($old, array_flip(self::DATES));
            }
            if (! empty($args['use_page'])) {
                $old = array_diff_key($old, array_flip(['stall', 'slot', 'state', ...self::DATES]));
            }
            $args += $old;
        }
        $dataset = $args['dataset'] ?? '';
        $def = DatasetRegistry::available($user)[$dataset] ?? null;
        if (! $dataset || empty($args['metrics'])) {
            SalesReportQuestion::ask('Bạn muốn thống kê chỉ số nào và theo nhóm nào?');
        }
        abort_unless($def !== null, 403);
        if (! empty($args['use_page'])) {
            if (! empty($page['unsupported']) || ($page['dataset'] ?? null) !== $dataset || ! isset($page['filters'])) {
                SalesReportQuestion::ask('Mình chưa xác định được bộ lọc của danh sách này. Bạn cho mình biết vựa hoặc kỳ cần xem nhé.');
            }
            $screen = $page['filters'];
            // Không tự đổi phạm vi khi AI nêu điều kiện mâu thuẫn với bộ lọc đang hiển thị.
            foreach (array_intersect_key($screen, $args) as $key => $value) {
                if ($args[$key] !== $value && ! in_array($key, self::DATES, true)) {
                    SalesReportQuestion::ask('Điều kiện bạn nêu khác với bộ lọc trên màn hình. Bạn muốn dùng bộ lọc nào?');
                }
            }
            if (isset($screen['period']) && (array_intersect(self::DATES, array_keys($args)) || ! empty($args['all_dates']))) {
                if (! empty($args['all_dates']) || ! isset($args['period']) || ReportPeriod::resolve($args, []) != ReportPeriod::resolve($screen, [])) {
                    SalesReportQuestion::ask('Kỳ bạn nêu khác kỳ trên màn hình. Bạn muốn xem khoảng ngày nào?');
                }
            }
            $args = $screen + $args;
        }
        // Xác thực lại sau khi ghép bộ lọc cũ, quyền và danh sách công cụ có thể đã đổi.
        $schema = DatasetRegistry::tool($user, ReportTools::available($user)['sales_by_stall']['function']['parameters']['properties']);
        AssistantTools::check($schema['function']['parameters'], $args);
        $metrics = array_values(array_unique($args['metrics']));
        $dimensions = array_values(array_unique($args['dimensions'] ?? []));
        $conditions = array_merge($args['filters'] ?? [], $args['having'] ?? []);
        $needed = array_unique([...$metrics, ...array_column($conditions, 'field')]);
        $state = $args['state'] ?? 'all';
        if (array_diff($needed, $def['metrics']) || array_diff($dimensions, $def['dimensions'])
            || ($state !== 'all' && ! in_array($state, $def['states'], true))
            || (isset($args['unit']) && $dataset !== 'stock')
            || (isset($args['slot']) && ! in_array('slot', $def['dimensions'], true))
            || array_diff(array_column($args['having'] ?? [], 'field'), $metrics)
            || ! in_array($args['sort_by'] ?? $metrics[0], $metrics, true)) {
            SalesReportQuestion::ask('Chỉ số, điều kiện hoặc nhóm chưa khớp với mục '.$def['title'].'. Bạn kiểm tra lại giúp mình nhé.');
        }
        if (in_array('due_amount', $needed, true) && $state !== 'pending') {
            SalesReportQuestion::ask('Tiền chờ bàn giao chỉ tính cho ca đã chốt chờ xác nhận. Bạn muốn xem các ca đó chứ?');
        }
        if (($args['unit'] ?? '') === 'all') {
            unset($args['unit']);
        }
        if (in_array('stock_qty', $needed, true) && ! array_intersect(['product', 'unit'], $dimensions)) {
            $dimensions[] = 'unit';
        }
        $name = trim($args['stall'] ?? '');
        $stall = $name !== '' && $name !== 'all' ? AssistantDirectory::stallId($user, $name) : null;
        if (isset($args['stall']) && ! $stall && $name !== 'all') {
            SalesReportQuestion::ask('Mình chưa nhận ra vựa trong phạm vi bạn được xem. Bạn kiểm tra lại mã vựa nhé.');
        }
        $from = $to = null;
        if (array_intersect(self::DATES, array_keys($args))) {
            if (! empty($args['all_dates']) || ! in_array('day', $def['dimensions'], true) || ! isset($args['period'])) {
                SalesReportQuestion::ask('Khoảng thời gian này chưa phù hợp. Tồn và dư nợ là số hiện tại, còn ca và phiếu có thể lọc theo ngày.');
            }
            [$start,$end] = ReportPeriod::resolve($args, []);
            $from = $start->toDateString();
            $to = $end->toDateString();
        } elseif ($dataset === 'sales' || (array_intersect($needed, MetricRegistry::SALES) && $state === 'all')) {
            ReportTools::clarify('period');
        }
        unset($args['use_page'], $args['all_dates']);

        return new self($dataset, $args, $metrics, $dimensions, $stall, $from, $to);
    }

    /** @param array<string,mixed> $lookup
     * @return array<string,mixed>
     */
    public static function fromLookup(array $lookup): array
    {
        $set = match ($lookup['resource'] ?? '') {
            'shifts_open' => ['shifts', 'shift_count', 'open'],
            'shifts_pending' => ['shifts', 'shift_count', 'pending'],
            'shifts_due' => ['shifts', 'shift_count', 'due'],
            'receipts_waiting' => ['receipts', 'receipt_count', 'waiting'],
            'receipts_short' => ['receipts', 'receipt_count', 'short'],
            default => null,
        };
        if (! $set || ! empty($lookup['query'])) {
            return [];
        }

        return ['dataset' => $set[0], 'metrics' => [$set[1]], 'state' => $set[2]]
            + array_intersect_key($lookup, array_flip(['stall', 'slot', ...self::DATES]));
    }
}
