<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Services\Crm\Analytics\QueryPlan;
use App\Support\MarketTime;
use Closure;
use Throwable;

/**
 * Tạo riêng cho từng câu hỏi. Lượt viết chỉ nhận chỉ số đã chọn và mã tạm.
 * $display chứa tên và số đã định dạng để thay vào lời nhận xét tại CRM.
 */
final class AssistantBrief
{
    /** @var list<array<string,mixed>> */
    private array $tables = [];

    /** @var array<string,string> */
    private array $display = [];

    /** @var array<string,string> */
    private array $units = [];

    /** @var array<string,int> */
    private array $directions = [];

    /** @var list<string> */
    private array $required = [];

    /** @var list<string> */
    private array $notes = [];

    private int $index = 0;

    /** @var array<string,mixed>|null */
    private ?array $access = null;

    /** Ghi nhận phạm vi trong chính giao dịch tạo báo cáo. */
    public function guard(User $actor): void
    {
        $ids = CrmAccess::stallIds($actor);
        if ($ids !== null) {
            sort($ids);
        }
        $access = [
            'id' => $actor->id, 'role' => $actor->role->value, 'scope' => $ids,
            'permissions' => CrmAccess::levels($actor), 'cost' => CrmAccess::seesCost($actor),
        ];
        $this->access ??= $access;
        abort_unless($this->access === $access && AssistantAgentTools::enabled(), 403);
    }

    /**
     * @param  array<string,mixed>  $answer
     * @param  array{base_url:string,model:string,key:string}  $config
     * @return array<string,mixed>
     */
    public function finish(array $answer, User $user, OpenAiToolClient $client, #[\SensitiveParameter] array $config, float $started, ?Closure $progress): array
    {
        $seconds = min(28, (int) floor(55 - (hrtime(true) / 1e9 - $started)));
        if (! $this->required || ! $this->access || ! in_array($answer['kind'], ['report', 'analysis', 'lookup', 'batch'], true)) {
            return $answer;
        }
        $text = $next = null;
        $stop = $answer['investigation']['stop'] ?? '';
        if ($seconds >= 3 && ! in_array($stop, ['partial', 'timeout'], true)) {
            $input = [
                'purpose' => isset($answer['investigation']) ? 'explain_change' : 'answer',
                'partial' => ! empty($answer['investigation']['missing']),
                'include_one_of' => $this->required,
                'tables' => $this->tables,
            ];
            if ($progress) {
                $progress('brief');
            }
            try {
                $options = $this->suggestions($answer);
                $reply = $client->brief($config, $input, $options, $seconds);
                $text = $this->render($reply['text']);
                if ($text !== null && in_array($reply['next'] ?? null, $options, true)) {
                    $next = $reply['next'];
                    $conversation = AssistantConversation::resume($user, $config, $answer['context']);
                    $answer['context'] = $conversation->reportContext(['suggested_read' => $next] + $conversation->filters);
                }
            } catch (Throwable $error) {
                // Lỗi lượt diễn giải không làm mất báo cáo, không ghi prompt hay phản hồi vào log.
                logger()->notice('mam.brief.unavailable', ['type' => $error::class]);
                $next = null;
            }
        }
        // Kiểm tra cả khi AI không trả được lời bình. Không giữ giao dịch khi gọi dịch vụ.
        AssistantReadSession::run($user, ['brief_finish'], function (User $actor) {
            $this->guard($actor);

            return [];
        });
        $source = $text !== null ? 'ai' : 'crm';
        $text ??= $this->fallback($answer);
        if ($text !== null) {
            $answer['brief'] = ['source' => $source, 'text' => $text, 'next' => $next, 'notes' => array_values(array_unique($this->notes))];
        }

        return $answer;
    }

    /**
     * Chỉ đề xuất các lượt đọc được hỗ trợ trên chính bộ lọc mới nhất.
     *
     * @param  array<string,mixed>  $answer
     * @return list<string>
     */
    private function suggestions(array $answer): array
    {
        if ($answer['kind'] !== 'report') {
            return [];
        }
        $filters = $answer['filters'];
        if ($filters['group'] === 'summary') {
            $options = ['So với kỳ liền trước thì sao?', 'Tách theo từng ngày'];
            if ($filters['metric'] === 'revenue') {
                $options[] = 'Xem mặt hàng có doanh thu cao nhất cùng kỳ';
            }
            if (($answer['summary']['new_debt'] ?? 0) > 0) {
                $options[] = 'Khách nào phát sinh nợ nhiều nhất trong kỳ này?';
            }

            return $options;
        }
        if ($filters['group'] === 'product' && count($answer['sections']) === 1
            && ($this->access['permissions']['stock'] ?? 0) > 0) {
            return ['Mặt hàng đầu bảng còn bao nhiêu trong kho?'];
        }
        if ($filters['group'] === 'debt' && ! $filters['customer'] && ($answer['sections'][0]['count'] ?? 0) > 1) {
            return ['Xem danh sách khách còn nợ từ cao xuống thấp'];
        }

        return [];
    }

    /** @param array<string,mixed> $answer */
    private function fallback(array $answer): ?string
    {
        $first = $answer['investigation']['findings'][0] ?? null;
        if ($first) {
            return $first['title'].'. '.$first['text'];
        }
        $table = $this->tables[0];
        $metric = $table['metric'];
        $value = $this->display['{A.'.$metric.'}'] ?? null;
        $label = AnalysisPlan::LABELS[$metric] ?? null;
        if (! $value || ! $label) {
            return null;
        }
        if ($table['group'] === 'summary') {
            $orders = $metric === 'revenue' ? $this->display['{A.orders_count}'] ?? null : null;

            return $label.' trong kỳ là '.$value.($orders ? ' từ '.$orders : '').'.';
        }
        if (isset($this->display['{A.name}'])) {
            $rows = [];
            foreach (['A', 'B', 'C', 'D'] as $id) {
                if (! isset($this->display['{'.$id.'.name}'], $this->display['{'.$id.'.'.$metric.'}']) || count($rows) >= count($table['rows'])) {
                    break;
                }
                $rows[] = $this->display['{'.$id.'.name}'].' ('.$this->display['{'.$id.'.'.$metric.'}'].')';
            }

            return $label.' · '.implode(', ', $rows).'.';
        }

        return null;
    }

    /** @param array<string,mixed> $answer */
    public function collect(array $answer): void
    {
        if ($answer['kind'] === 'report') {
            $this->report($answer);
        } elseif ($answer['kind'] === 'analysis') {
            $this->analysis($answer);
        }
    }

    /** @param list<array<string,mixed>> $rows */
    public function analytics(QueryPlan $plan, array $rows, int $total): void
    {
        $this->add($plan->dataset, $plan->metrics[0], $rows, [
            'dimensions' => $plan->dimensions,
            'filtered' => ! empty($plan->args['filters']) || ! empty($plan->args['having']),
            'multiple_units' => count(array_unique(array_column($rows, 'unit'))) > 1,
            'state' => $plan->args['state'] ?? 'all',
            'period' => $plan->from && $plan->to ? self::period($plan->from, $plan->to) : null,
            'sample' => $total > min(4, count($rows)), 'sort' => $plan->args['sort_by'] ?? $plan->metrics[0],
            'order' => $plan->args['order'] ?? 'desc',
        ]);
    }

    /** @param list<array<string,mixed>> $rows */
    public function lookup(string $resource, array $rows): void
    {
        $metric = match ($resource) {
            'customer_ledger' => 'debt_balance',
            'dashboard', 'stall_revenue' => 'revenue',
            'stock', 'stock_aging' => 'stock_qty',
            'payables' => 'payable',
            'hub_profit', 'overview_hub' => 'hub_profit',
            'tasks' => 'tasks_count',
            default => null,
        };
        if (! $metric || ! $rows) {
            return;
        }
        if (array_sum(array_column($rows, 'missing_prices')) > 0) {
            $this->notes[] = 'Còn phiếu hoặc lô thiếu giá, số tiền chưa đầy đủ.';
        }
        $this->add($resource, $metric, $rows, ['sample' => true]);
    }

    /** @param array<string,mixed> $report */
    private function report(array $report): void
    {
        $query = $report['filters'];
        $metric = $query['metric'];
        $group = $query['group'];
        if ($group === 'summary' && $report['warnings'] && empty($report['summary'][$metric])) {
            return;
        }
        $rows = [];
        $order = $query['ascending'] ? 'asc' : 'desc';
        if ($group === 'summary') {
            $rows[] = $report['summary'];
        } else {
            if ($group === 'day' && ! $query['ranked']) {
                $order = 'chronological';
            }
            $sections = $report['sections'];
            foreach (array_slice($sections, 0, 4) as $section) {
                $candidates = $section['rows'];
                if ($order === 'chronological' && count($candidates) > 4) {
                    $candidates = [$candidates[0], ...array_slice($candidates, -3)];
                }
                foreach (array_slice($candidates, 0, count($sections) > 1 ? 1 : 4) as $row) {
                    // Chỉ lấy thêm các chỉ số hiện trên dòng của bảng, không lấy giá vốn hay mã nội bộ.
                    $entry = array_intersect_key($row, array_flip(['label', 'unit', $metric, 'revenue', 'orders_count', 'base_qty']));
                    $total = $section['quantity'] ?? $report['summary'][$metric] ?? null;
                    if ($total > 0 && $row[$metric] >= 0 && $row[$metric] <= $total && in_array($metric, ['revenue', 'debt_balance', 'base_qty', 'stock_qty'], true)) {
                        $entry['share_pct'] = 100 * $row[$metric] / $total;
                    }
                    $rows[] = $entry;
                }
            }
            if ($group === 'debt' && ! $query['customer'] && $rows) {
                $rows[0]['total_debt'] = $report['summary']['debt_balance'];
            }
        }
        $snapshot = in_array($group, ['debt', 'stock'], true);
        if ($query['stall_id'] || $query['slot']) {
            $this->notes[] = $report['scope'].($query['slot'] ? ' · '.$report['slot'] : '');
        }
        $this->add($group, $metric, $rows, [
            'order' => $order, 'sort' => $metric, 'multiple_units' => count($report['sections']) > 1,
            'period' => $snapshot ? 'hiện tại' : self::period($query['from'], $query['to']),
            'filtered_item' => ! empty($query['product']) || ! empty($query['customer']),
            'provisional' => $report['open_shifts'] > 0,
        ]);
        if ($report['open_shifts'] > 0) {
            $this->notes[] = 'Có ca đang mở, số liệu có thể thay đổi.';
        }
        array_push($this->notes, ...$report['warnings']);
    }

    /** @param array<string,mixed> $answer */
    private function analysis(array $answer): void
    {
        $metric = $answer['columns'][0]['key'];
        $prior = array_values($answer['_evidence'] ?? []);
        $rows = [];
        $separate = in_array($answer['sort'], ['stock_qty', 'base_qty', 'reorder_qty'], true)
            || (in_array($answer['sort'], ['change', 'previous'], true) && $metric === 'base_qty');
        $units = $separate ? array_unique(array_column($answer['rows'], 'unit')) : [];
        $seen = [];
        foreach ($answer['rows'] as $key => $row) {
            if (count($units) > 1 && isset($seen[$row['unit']])) {
                continue;
            }
            $seen[$row['unit'] ?? ''] = true;
            $values = $row['values'];
            if ($answer['group'] !== 'summary') {
                $values['label'] = $row['label'];
            }
            $values['unit'] = $row['unit'];
            $before = $prior[$key] ?? [];
            foreach (['orders_count', 'base_qty', 'expenses_total'] as $field) {
                if (isset($values[$field], $before[$field]) && $field !== $metric) {
                    $values['prior_'.$field] = $before[$field];
                }
            }
            if ($metric === 'revenue' && ($before['orders_count'] ?? 0) > 0 && isset($values['previous'])) {
                $values['prior_basket'] = round($values['previous'] / $before['orders_count']);
            }
            $rows[] = $values;
            if (count($rows) === 4) {
                break;
            }
        }
        $info = [
            'period' => self::period($answer['from'], $answer['to']),
            'order' => $answer['ascending'] ? 'asc' : 'desc', 'sort' => $answer['sort'],
            'filtered' => ! empty($answer['conditions']), 'multiple_units' => count($units) > 1,
        ];
        if (in_array('Có ca đang mở, số liệu có thể thay đổi.', $answer['warnings'], true)) {
            $info['provisional'] = true;
        }
        if ($answer['compare_from']) {
            $info['comparison'] = self::period($answer['compare_from'], $answer['compare_to']);
        }
        if (isset($answer['_stall']) || $answer['slot'] !== 'Tất cả ca') {
            $info['scoped'] = true;
        }
        if ($answer['target_days']) {
            $info['target_days'] = (int) $answer['target_days'];
        }
        $this->add($answer['group'], $metric, $rows, $info);
        foreach ($answer['warnings'] as $note) {
            if ($note === 'Không tính % thay đổi khi kỳ đối chiếu bằng 0 hoặc âm.' && $answer['group'] !== 'summary') {
                $note = 'Một số dòng không có tỷ lệ tăng giảm vì kỳ trước bằng 0 hoặc âm.';
            }
            $this->notes[] = $note;
        }
    }

    private static function period(string $from, string $to): string
    {
        $today = MarketTime::today();
        if ($from === $to) {
            return match ($from) {
                $today->toDateString() => 'hôm nay',
                $today->subDay()->toDateString() => 'hôm qua',
                default => $from,
            };
        }

        return $from.'…'.$to;
    }

    /**
     * Tên và đơn vị tự đặt chỉ tồn tại ở bảng thay thế bên trong CRM.
     *
     * @param  list<array<string,mixed>>  $rows
     * @param  array<string,mixed>  $info
     */
    private function add(string $group, string $metric, array $rows, array $info): void
    {
        $data = $focus = [];
        foreach (array_slice($rows, 0, 4) as $row) {
            if (! isset($row[$metric]) || $this->index >= 20) {
                continue;
            }
            $id = chr(65 + $this->index++);
            if ($group === 'summary' && ($row['orders_count'] ?? 0) > 0 && isset($row['revenue'])) {
                $row['basket'] = round($row['revenue'] / $row['orders_count']);
            }
            $values = [];
            if (isset($row['label']) && $row['label'] !== '') {
                $this->display['{'.$id.'.name}'] = $row['label'];
                $values['{'.$id.'.name}'] = $group;
            }
            foreach ($row as $key => $value) {
                if ((! is_int($value) && ! is_float($value)) || ! is_finite($value)) {
                    continue;
                }
                $type = in_array($key, ['previous', 'change'], true) ? $metric : $key;
                $format = match ($type) {
                    'stock_qty','base_qty','prior_base_qty','reorder_qty' => 'quantity',
                    'orders_count','prior_orders_count' => 'orders',
                    'growth_pct','share_pct' => 'percent',
                    'days_left' => 'days',
                    'tasks_count','missing_prices','lots_count','stall_count','shift_count','receipt_count',
                    'short_count','product_count','customer_count','lot_count' => 'count',
                    'due_amount' => 'money',
                    'debt_balance','total_debt','basket','prior_basket','prior_expenses_total','payable','hub_profit' => 'money',
                    default => isset(SalesReportQuestion::METRICS[$type]) ? 'money' : null,
                };
                if (! $format) {
                    continue;
                }
                $ref = '{'.$id.'.'.$key.'}';
                $suffix = match ($format) {
                    'quantity' => ' '.($row['unit'] ?? ''),
                    'orders' => ' đơn', 'money' => ' đ', 'days' => ' ngày', 'percent' => '%',
                    default => '',
                };
                $scale = match ($format) {
                    'quantity' => 3, 'percent' => 1, 'days' => 2, default => 0,
                };
                if (in_array($key, ['change', 'growth_pct'], true)) {
                    $this->directions[$ref] = $value <=> 0;
                }
                $magnitude = isset($this->directions[$ref]) ? abs($value) : $value;
                $number = number_format($magnitude, $scale, ',', '.');
                if ($scale) {
                    $number = rtrim(rtrim($number, '0'), ',');
                }
                if ($scale && $magnitude > 0 && $magnitude < 10 ** -$scale) {
                    $number = 'dưới '.number_format(10 ** -$scale, $scale, ',', '.');
                }
                $this->display[$ref] = $number.$suffix;
                $values[$ref] = $scale && abs($value) >= 10 ** -$scale ? round($value, $scale) : $value;
                if ($format === 'quantity') {
                    $unit = mb_strtolower(trim($suffix));
                    $this->units[$unit] ??= 'u'.(count($this->units) + 1);
                    $values['unit_group'] = $this->units[$unit];
                }
                if ($key === $metric || $key === 'change' || $key === 'growth_pct' || $key === 'total_debt') {
                    $focus[] = $ref;
                }
            }
            $data[] = $values;
        }
        if ($focus) {
            if (! $this->required) {
                $this->required = $focus;
            }
            $this->tables[] = ['group' => $group, 'metric' => $metric, 'rows' => $data] + $info;
        }
    }

    private function render(string $text): ?string
    {
        $text = trim($text);
        preg_match_all('/\{([A-T])\.([a-z_]+)\}/', $text, $refs);
        if (! array_intersect($this->required, $refs[0]) || array_diff($refs[0], array_keys($this->display))) {
            return null;
        }
        $plain = str_replace($refs[0], '', $text);
        if (preg_match('/[\pN{}<>#\[\]*%₫$?]|https?:|www\.|(?:mình|mầm|tôi|em)\s+(?:vừa\s+|đã\s+|sẽ\s+)(?:gửi|thêm|tạo|ghi|chốt|xóa|sửa|lưu|đổi|duyệt)|(?:mật khẩu|api key|đường dẫn|quá hạn|đến hạn|đã (?:gửi|lưu|tạo|xóa|cập nhật|xác nhận))/iu', $plain)) {
            return null;
        }
        // Số liệu từng dòng phải đi cùng tên đối tượng tương ứng.
        foreach ($refs[1] as $i => $id) {
            $name = '{'.$id.'.name}';
            if (isset($this->display[$name]) && ! in_array($name, $refs[0], true) && $refs[2][$i] !== 'total_debt') {
                return null;
            }
        }

        // Loại lời nhận xét đảo chiều. Giữ nguyên dấu âm khi câu không có động từ chỉ hướng.
        $display = $this->display;
        foreach ($this->directions as $ref => $sign) {
            $position = strpos($text, $ref);
            if ($position === false) {
                continue;
            }
            $before = substr($text, 0, $position);
            if (preg_match('/\b(tăng|giảm|sụt|tăng thêm|giảm bớt|tăng khoảng|giảm khoảng)\s*$/iu', $before, $match)) {
                $direction = str_starts_with(mb_strtolower($match[1]), 'tăng') ? 1 : -1;
                if ($sign !== $direction) {
                    return null;
                }
            } elseif ($sign < 0) {
                $display[$ref] = '-'.$display[$ref];
            }
        }
        if (mb_strlen($text) > 185 && ! str_contains($text, "\n")) {
            $text = preg_replace('/\. (?=\p{Lu})/u', ".\n", $text, 1) ?? $text;
        }

        return strtr($text, $display);
    }
}
