<?php

namespace App\Services\Crm;

use App\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/** Từng vòng mở giao dịch đọc riêng. Không giữ kết nối đọc trong lúc chờ nhà cung cấp. */
final class AssistantInvestigation
{
    public const MAX_TABLES = 5;

    public const TARGETS = [
        'stall' => 'inspect_stalls', 'product' => 'inspect_products', 'stock' => 'inspect_stock',
        'customer' => 'inspect_customers', 'debt' => 'inspect_debts', 'slot' => 'inspect_shifts',
        'day' => 'inspect_days', 'expenses' => 'inspect_expenses',
    ];

    private const TOOLS = [
        'inspect_stalls' => ['stall', 'So sánh các vựa để khoanh vùng biến động.'],
        'inspect_products' => ['product', 'Đối chiếu mặt hàng và lượng bán.'],
        'inspect_stock' => ['product', 'Đối chiếu mặt hàng, lượng bán và tồn hiện tại.'],
        'inspect_customers' => ['customer', 'Kiểm tra khách mua, số đơn và doanh thu hai kỳ.'],
        'inspect_debts' => ['customer', 'Đối chiếu khách và số dư nợ hiện tại.'],
        'inspect_shifts' => ['slot', 'So sánh các loại ca bán.'],
        'inspect_days' => ['day', 'Xác định ngày thay đổi mạnh nhất giữa hai kỳ cùng độ dài.'],
        'inspect_expenses' => ['summary', 'Kiểm tra chi phí phát sinh khi lãi ròng hoặc dòng tiền thay đổi.'],
    ];

    public function __construct(private readonly AssistantAnalysis $analysis, private readonly OpenAiToolClient $ai) {}

    /**
     * @param  array<string,mixed>  $input
     * @param  array{base_url:string,model:string,key:string}  $config
     * @return array<string,mixed>
     */
    public function run(User $user, array $input, AssistantConversation $conversation, #[\SensitiveParameter] array $config, float $started, ?Closure $progress = null, ?AssistantBrief $brief = null): array
    {
        abort_unless(AssistantAgentTools::enabled(), 403);
        $baseline = AssistantReadSession::run($user, ['investigate'], function (User $actor) use ($input, $conversation, $brief) {
            $brief?->guard($actor);
            [$args, $applied] = AssistantBusinessMemory::apply($actor, 'crm_investigate', $input);
            $previous = $conversation->filters;
            $last = $args['mode'] === 'refine' ? ($previous['analysis'] ?? AnalysisPlan::fromReport($actor, $previous)) : [];
            if ($last === null) {
                SalesReportQuestion::ask('Bạn muốn điều tra chỉ số và kỳ bán nào?');
            }
            if (! empty($last['conditions'])) {
                SalesReportQuestion::ask('Bảng trước có ngưỡng lọc riêng. Bạn cho mình kỳ và phạm vi muốn phân tích để tránh tính nhầm cả vựa nhé.');
            }
            $metric = $args['metric'] ?? $last['metrics'][0] ?? 'revenue';
            if (! isset(SalesReportQuestion::METRICS[$metric])) {
                SalesReportQuestion::ask('Bạn chọn chỉ số bán hàng cần đối chiếu giữa hai kỳ nhé.');
            }
            $filter = array_intersect_key($last, array_flip(['period', 'days', 'from', 'to', 'compare', 'compare_from', 'compare_to', 'slot', 'stall', 'product', 'unit', 'customer']));
            if (isset($args['period'])) {
                unset($filter['period'], $filter['days'], $filter['from'], $filter['to']);
            }
            if (isset($args['compare'])) {
                unset($filter['compare_from'], $filter['compare_to']);
            }
            unset($args['metric'], $args['mode'], $args['direction'], $args['targets']);
            $filter = $args + $filter;
            if (($filter['compare'] ?? 'none') === 'none') {
                $filter['compare'] = 'previous_period';
            }
            $group = isset($filter['product']) || isset($filter['unit']) || $metric === 'base_qty' ? 'product'
                : (isset($filter['customer']) ? 'customer' : 'summary');
            $profile = AssistantBusinessMemory::profile($actor);

            return [
                'filter' => $filter, 'metric' => $metric, 'group' => $group, 'applied' => $applied,
                'threshold' => (int) ($profile['low_stock_days']['value'] ?? AssistantBusinessMemory::LOW_STOCK_DAYS),
                'stock_rule' => $profile['low_stock_days']['description'] ?? null,
                'permissions' => self::permissions($actor),
            ];
        });
        $filter = $baseline['filter'];
        $calendar = array_intersect_key($filter, array_flip(AnalysisPlan::CALENDAR));
        $metric = $baseline['metric'];
        $permissions = $baseline['permissions'];
        $threshold = $baseline['threshold'];
        $direction = $input['direction'] ?? 'auto';
        $signals = $findings = $results = $scopes = $seen = [];
        $focus = 'all';
        $tool = 'baseline';
        $highlight = null;
        $stop = 'limit';
        $context = null;
        for ($step = 0; $step < self::MAX_TABLES; $step++) {
            if ($progress) {
                $progress($tool, $step + 1);
            }
            $group = $step === 0 ? $baseline['group'] : self::TOOLS[$tool][0];
            $targetMetric = match (true) {
                $tool === 'inspect_expenses' => 'expenses_total',
                $group === 'product' && $metric === 'net_profit' => 'profit',
                default => $metric,
            };
            $args = $filter;
            if ($focus !== 'all') {
                $args['stall'] = $scopes[$focus]['code'];
            }
            $args += [
                'mode' => 'new', 'metrics' => self::columns($group, $targetMetric, $tool), 'group' => $group,
                'limit' => 5, 'sort' => 'change', 'order' => $direction === 'up' ? 'desc' : 'asc',
            ];
            $seen[$tool][$focus] = true;
            if ($tool === 'inspect_stock' || $tool === 'inspect_debts') {
                $seen[$tool === 'inspect_stock' ? 'inspect_products' : 'inspect_customers'][$focus] = true;
            }
            $read = AssistantReadSession::run($user, [$tool], function (User $actor) use ($permissions, $args, $conversation, $scopes, $focus, $calendar) {
                self::guard($actor, $permissions);
                $table = $this->analysis->answer($actor, $args, $conversation, $calendar);
                if ($focus !== 'all' && $table['_stall'] !== $scopes[$focus]['id']) {
                    SalesReportQuestion::ask('Mã vựa vừa thay đổi. Bạn chạy lại phân tích nhé.');
                }
                $refs = [];
                if ($table['group'] === 'stall') {
                    $allowed = array_column(CrmAccess::stalls($actor), null, 'id');
                    foreach (array_keys($table['_evidence']) as $index => $id) {
                        if (isset($allowed[$id])) {
                            $refs['S'.($index + 1)] = $allowed[$id];
                        }
                    }
                }

                return ['table' => $table, 'refs' => $refs];
            });
            $scopes += $read['refs'];
            $answer = $read['table'];
            $brief?->collect($answer);
            $ref = 'E'.($step + 1);
            $signal = AssistantEvidence::signal($answer, $tool, $focus, $ref, $threshold);
            if ($step === 0 && ! empty($input['targets'])) {
                $signal['requested'] = array_values(array_unique($input['targets']));
            }
            $signals[] = $signal;
            $finding = AssistantEvidence::finding($answer, $threshold);
            $findings[] = $finding + ['ref' => $ref, 'index' => $step, 'scope' => $answer['scope'], 'group' => $answer['title']];
            if ($step === 0) {
                $direction = $finding['trend'] === 'up' ? 'up' : ($finding['trend'] === 'down' ? 'down' : $direction);
                // Giữ nguyên ngày đã giải quyết nếu qua nửa đêm trong lúc chờ AI.
                $filter = array_intersect_key($filter, array_flip(['stall', 'slot', 'product', 'unit', 'customer'])) + [
                    'period' => 'range', 'from' => $answer['from'], 'to' => $answer['to'],
                    'compare' => 'range', 'compare_from' => $answer['compare_from'], 'compare_to' => $answer['compare_to'],
                ];
            }
            $context = $answer['context'];
            unset($answer['context'], $answer['_evidence'], $answer['_stall']);
            $results[] = $answer;
            if ($step + 1 >= self::MAX_TABLES) {
                break;
            }
            $tools = self::nextTools($baseline, $signals, $scopes, $seen);
            $remaining = (int) floor(48 - (hrtime(true) / 1e9 - $started));
            if ($remaining < 3) {
                $stop = 'timeout';
                break;
            }
            try {
                [$name, $params] = $this->ai->nextRead($config, $signals, $tools, min(18, $remaining), $progress);
            } catch (HttpResponseException|ValidationException) {
                // Không chuyển lời gọi bị từ chối sang bộ thực thi nghiệp vụ.
                $stop = 'partial';
                break;
            }
            if ($name === 'finish') {
                $highlight = $params['highlight'] ?? null;
                $stop = 'complete';
                break;
            }
            $focus = $params['scope'] ?? 'all';
            if (! isset(self::TOOLS[$name], $tools[$name]) || isset($seen[$name][$focus]) || ($focus !== 'all' && ! isset($scopes[$focus]))) {
                $stop = 'partial';
                break;
            }
            $tool = $name;
        }
        AssistantReadSession::run($user, ['investigation_finish'], function (User $actor) use ($permissions, $brief) {
            $brief?->guard($actor);
            self::guard($actor, $permissions);

            return [];
        });

        if (isset($seen['inspect_stock'], $baseline['stock_rule'])) {
            $baseline['applied'][] = $baseline['stock_rule'];
        }
        $covered = array_keys($seen);
        if ($baseline['group'] === 'product' || $baseline['group'] === 'customer') {
            $covered[] = self::TARGETS[$baseline['group']];
        }
        $missing = [];
        foreach (array_unique($input['targets'] ?? []) as $target) {
            $name = self::TARGETS[$target];
            if (! in_array($name, $covered, true)) {
                $missing[] = match ($name) {
                    'inspect_stock' => 'Tồn kho', 'inspect_debts' => 'Dư nợ', 'inspect_expenses' => 'Chi phí',
                    default => AnalysisPlan::GROUPS[self::TOOLS[$name][0]],
                };
            }
        }

        return [
            'kind' => 'batch', 'context' => $context, 'results' => $results, 'applied' => $baseline['applied'],
            'investigation' => ['findings' => $findings, 'highlight' => $highlight, 'stop' => $stop, 'calls' => count($results), 'missing' => $missing],
        ];
    }

    /** @return array<string,mixed> */
    private static function permissions(User $user): array
    {
        return [
            'role' => $user->role->value, 'stalls' => array_column(CrmAccess::stalls($user), 'code', 'id'),
            'stock' => CrmAccess::canView($user, 'stock'), 'customers' => CrmAccess::canView($user, 'customers'),
        ];
    }

    /** @param array<string,mixed> $permissions */
    private static function guard(User $actor, array $permissions): void
    {
        abort_unless(AssistantAgentTools::enabled() && self::permissions($actor) === $permissions, 403);
    }

    /** @return list<string> */
    private static function columns(string $group, string $metric, string $tool): array
    {
        $columns = [$metric, 'orders_count', 'revenue'];
        if (in_array($metric, ['net_profit', 'net_collected'], true)) {
            $columns[] = 'expenses_total';
        }
        if ($group === 'product') {
            $columns[] = 'base_qty';
        }
        if ($tool === 'inspect_stock') {
            array_push($columns, 'stock_qty', 'days_left');
        }
        if ($tool === 'inspect_debts') {
            $columns[] = 'debt_balance';
        }

        return array_values(array_unique($columns));
    }

    /**
     * @param  array<string,mixed>  $baseline
     * @param  list<array<string,mixed>>  $signals
     * @param  array<string,mixed>  $scopes
     * @param  array<string,mixed>  $seen
     * @return array<string,array<string,mixed>>
     */
    private static function nextTools(array $baseline, array $signals, array $scopes, array $seen): array
    {
        $tools = [];
        $metric = $baseline['metric'];
        $p = $baseline['permissions'];
        foreach (self::TOOLS as $name => [$group, $description]) {
            if ($baseline['group'] === 'product' && $name !== 'inspect_stock'
                || $baseline['group'] === 'customer' && $name !== 'inspect_debts'
                || $name === 'inspect_stalls' && (($baseline['filter']['stall'] ?? 'all') !== 'all' || count($p['stalls']) <= 1)
                || $name === 'inspect_shifts' && ($baseline['filter']['slot'] ?? 'all') !== 'all'
                || $name === 'inspect_days' && (! $signals[0]['same_duration'] || count($signals[0]['rows']) === 0)
                || $name === 'inspect_expenses' && ! in_array($metric, ['net_profit', 'net_collected'], true)
                || $name === 'inspect_stock' && ! $p['stock']
                || $name === 'inspect_debts' && ! $p['customers']
                || $group === 'product' && ! in_array($metric, ['revenue', 'profit', 'net_profit', 'orders_count', 'base_qty'], true)
                || $group === 'customer' && ! in_array($metric, ['revenue', 'orders_count', 'new_debt'], true)) {
                continue;
            }
            $options = $name === 'inspect_stalls' ? ['all'] : ['all', ...array_keys($scopes)];
            $options = array_values(array_diff($options, array_keys($seen[$name] ?? [])));
            if (! $options) {
                continue;
            }
            $tools[$name] = AssistantAgentTools::tool($name, $description, ['scope' => ['type' => 'string', 'enum' => $options]], in_array('all', $options, true) ? [] : ['scope']);
        }
        // Cùng một bảng tồn kho đã bao gồm sản phẩm, sổ nợ đã bao gồm khách.
        $pending = [];
        foreach ($signals[0]['requested'] ?? [] as $target) {
            $name = self::TARGETS[$target];
            if (isset($tools[$name]) && ! isset($seen[$name])) {
                $pending[$name] = $tools[$name];
            }
        }
        if (isset($pending['inspect_stock'])) {
            unset($pending['inspect_products']);
        }
        if (isset($pending['inspect_debts'])) {
            unset($pending['inspect_customers']);
        }
        if ($pending && $signals[0]['rows'] && $signals[0]['rows'][0]['trend'] !== 'absent') {
            return $pending;
        }
        $tools['finish'] = AssistantAgentTools::tool('finish', 'Dừng và chọn bảng quan trọng nhất đã đọc.', [
            'highlight' => ['type' => 'string', 'enum' => array_column($signals, 'ref')],
        ], []);

        return $tools;
    }
}
