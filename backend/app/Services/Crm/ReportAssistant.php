<?php

namespace App\Services\Crm;

use App\Models\BusinessMemory;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\User;
use App\Services\Crm\Analytics\SemanticQueryEngine;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Dùng cùng dịch vụ với ReportController::stallRevenue. Chỉ chọn cột, nhóm và sắp xếp
 * sau khi lấy đúng các ca theo quyền. Không dùng câu chat làm biểu thức truy vấn.
 */
final class ReportAssistant
{
    public function __construct(
        private readonly StallReportService $reports,
        private readonly OpenAiToolClient $ai,
        private readonly ReportAiSettings $settings,
        private readonly AssistantAnalysis $analysis,
        private readonly AssistantInvestigation $investigation,
    ) {}

    /** @return array{kind:string,fields:array<string,mixed>} */
    public function clarifyReceipt(User $user, string $field, string $reply): array
    {
        abort_unless(CrmAccess::canView($user, 'reports_stall'), 403);
        AssistantTools::authorize($user, 'receipt_create');
        $fields = $this->ai->receiptAnswer($user, $this->settings->current(), $field, $reply);

        return ['kind' => 'receipt_answer', 'fields' => $fields];
    }

    /**
     * @param  array<string,mixed>  $page
     * @return array<string, mixed>
     */
    public function answer(User $user, string $question, ?string $context = null, #[\SensitiveParameter] ?string $image = null, bool $receipt = false, ?Closure $progress = null, bool $withBrief = false, array $page = []): array
    {
        abort_unless(CrmAccess::canView($user, 'reports_stall'), 403);
        $config = $this->settings->current();
        $conversation = AssistantConversation::resume($user, $config, $context);
        $started = hrtime(true) / 1e9;
        $brief = $withBrief && config('market.mam_brief') && AssistantAgentTools::enabled() && ! $receipt && $image === null
            ? new AssistantBrief : null;
        $page = AssistantAgentTools::copilot() && $page && ! $receipt && $image === null
            ? AssistantReadSession::run($user, ['page_context'], fn (User $actor) => AssistantPage::resolve($actor, $page)) : [];
        $answer = $this->resolve($user, $config, $question, $conversation, $image, $receipt, $started, $progress, $brief, $page);

        return $brief ? $brief->finish($answer, $user, $this->ai, $config, $started, $progress) : $answer;
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  array<string,mixed>  $page
     * @return array<string,mixed>
     */
    private function resolve(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, #[\SensitiveParameter] ?string $image, bool $receipt, float $started, ?Closure $progress, ?AssistantBrief $brief, array $page): array
    {
        $kinds = [];
        if (AssistantAgentTools::enabled() && ! $receipt && $image === null && $user->isOwner()) {
            $kinds = AssistantReadSession::run($user, ['memory_types'], static function (User $actor) {
                AssistantTools::authorize($actor, 'business_memory');

                return ['keys' => BusinessMemory::query()->where('user_id', $actor->id)->distinct()->pluck('kind')->all()];
            })['keys'];
        }
        [$tool, $args] = $this->ai->respond($user, $config, $question, $conversation, $image, $receipt, $kinds, $progress, $page);
        if ($tool === 'crm_outlook') {
            return AssistantReadSession::run($user, [$tool], fn (User $actor) => app(MamOutlook::class)->run($actor,$args,$conversation));
        }
        if ($tool === 'crm_schedule' && AssistantSchedule::enabled()) {
            return AssistantReadSession::run($user, ['crm_schedule'], static fn (User $actor) => AssistantSchedule::suggest($actor, $args, $conversation));
        }
        if ($tool === 'crm_guide' && AssistantKnowledge::enabled()) {
            return AssistantKnowledge::answer($user, $conversation, $args['query'], $question, $this->ai, $config, $started, $progress, $args['related']??[]);
        }
        if ($tool === 'crm_investigate') {
            try {
                return $this->investigation->run($user, $args, $conversation, $config, $started, $progress, $brief);
            } catch (ValidationException $error) {
                if (isset($error->errors()['period'])) {
                    return $conversation->chat($question, $error->errors()['question'][0], true);
                }
                throw $error;
            }
        }
        if ($progress && $tool !== 'crm_reply') {
            $progress(match (true) {
                $tool === 'crm_memory' => 'memory',
                $tool === 'receipt_create' => 'matching',
                $tool === 'crm_operation', isset(AssistantTools::ACTIONS[$tool]), $tool === 'restock_draft' => 'draft',
                default => 'reading',
            });
        }
        if ($tool === 'crm_memory') {
            return AssistantReadSession::run($user, ['crm_memory'], function (User $actor) use ($args, $conversation, $brief) {
                $answer = AssistantBusinessMemory::answer($actor, $args, $conversation, $this->analysis);
                if ($answer['kind'] === 'analysis') {
                    $brief?->guard($actor);
                    $brief?->collect($answer);
                }

                return $answer;
            });
        }
        if ($tool === 'crm_reply') {
            if ($args['topic'] === 'outside_crm') {
                return ['kind' => 'chat', 'message' => 'Mình chỉ hỗ trợ công việc trong CRM thôi nhé. Mình có thể giúp bạn xem doanh số hoặc tìm mặt hàng bán chạy.', 'context' => $conversation->reportContext($conversation->filters)];
            }
            $message = trim($args['message'] ?? '');
            if ($message === '') {
                ReportTools::invalid('Chưa có nội dung phản hồi.');
            }

            $reply = $conversation->chat($question, $message);
            if ($args['topic'] === 'crm_draft') {
                $reply['copyable'] = true;
            } elseif (isset($args['next']) && in_array($args['topic'], ['greeting', 'crm_help'], true)) {
                $reply['suggestion'] = AssistantTools::suggestions($user)[$args['next']];
            }

            return $reply;
        }
        if ($tool === 'crm_operation') {
            AssistantOperations::authorize($user, $args['operation']);

            return ['kind' => 'operation', 'task' => $args, 'title' => AssistantOperations::TASKS[$args['operation']][0], 'context' => $conversation->reportContext([])];
        }
        if (isset(AssistantTools::ACTIONS[$tool])) {
            AssistantTools::authorize($user, $tool);
            if ($tool === 'receipt_create') {
                $text = $image === null ? $question : null;
                $match = static function (User $actor) use ($args, $text) {
                    AssistantTools::authorize($actor, 'receipt_create');

                    return AssistantReceiptMemory::recall($actor, AssistantReceiptSource::check($args, $text));
                };
                $args = config('market.mam_v2') ? AssistantReadSession::run($user, ['receipt_match'], $match) : $match($user);
            }

            return ['kind' => 'draft', 'tool' => $tool, 'fields' => $args, 'context' => $conversation->reportContext([])];
        }
        if (! config('market.mam_v2')) {
            return $this->read($user, $question, $tool, $args, $conversation);
        }
        $steps = $tool === 'crm_read_plan' ? $args['steps'] : [[$tool, $args]];

        return AssistantReadSession::run($user, array_column($steps, 0), function (User $actor) use ($question, $conversation, $config, $steps, $brief, $page) {
            $brief?->guard($actor);
            $results = $applied = [];
            $cursor = $conversation;
            foreach ($steps as [$name, $params]) {
                if (count($steps) > 1 && ! AssistantAgentTools::readable($name)) {
                    ReportTools::invalid();
                }
                if (AssistantAgentTools::enabled() && ! in_array($name, ['open_crm', 'crm_lookup', 'current_record'], true)) {
                    [$params, $used] = AssistantBusinessMemory::apply($actor, $name, $params);
                    array_push($applied, ...$used);
                }
                $answer = $this->read($actor, $question, $name, $params, $cursor, $brief, $page);
                $brief?->collect($answer);
                if (count($steps) === 1 || $answer['kind'] === 'chat') {
                    return $answer + ['applied' => $applied];
                }
                // Mỗi bước refine tham chiếu bảng gần nhất, không chuyển các dòng cho nhà cung cấp.
                if ($answer['kind'] !== 'lookup' || $name === 'query_analytics' || ($name === 'crm_lookup' && ! $cursor->filters && AssistantAgentTools::copilot())) {
                    $cursor = AssistantConversation::resume($actor, $config, $answer['context']);
                }
                unset($answer['context']);
                $results[] = $answer;
            }

            return ['kind' => 'batch', 'results' => $results, 'context' => $cursor->reportContext($cursor->filters), 'applied' => array_values(array_unique($applied))];
        });
    }

    /**
     * @param  array<string,mixed>  $args
     * @param  array<string,mixed>  $page
     * @return array<string,mixed>
     */
    private function read(User $user, string $question, string $tool, array $args, AssistantConversation $conversation, ?AssistantBrief $brief = null, array $page = []): array
    {
        if (AssistantAgentTools::copilot() && $tool === 'current_record') {
            $target = $args['target'] ?? (isset($page['id']) ? 'page' : 'previous');

            return AssistantPage::record($user, $target === 'page' ? $page : ($conversation->filters['record'] ?? []), $conversation);
        }
        if (AssistantAgentTools::copilot() && $tool === 'crm_lookup') {
            return AssistantDirectory::lookup($user, $args, $conversation, $brief);
        }
        if ($tool === 'open_crm' || $tool === 'crm_lookup') {
            return AssistantDirectory::answer($user, $tool, $args, $brief) + ['context' => $conversation->reportContext([])];
        }
        try {
            if ($tool === 'query_analytics' && AssistantAgentTools::copilot()) {
                return app(SemanticQueryEngine::class)->answer($user, $args, $conversation, $page, $brief);
            }
            if ($tool === 'crm_analyze') {
                return $this->analysis->answer($user, $args, $conversation);
            }
            if ($tool === 'restock_draft') {
                return $this->analysis->restock($user, $args['target_days'], $conversation);
            }
            if (($args['mode'] ?? '') === 'refine' && isset($conversation->filters['analysis'])) {
                SalesReportQuestion::ask('Bạn muốn giữ điều kiện nào của bảng phân tích vừa rồi?');
            }
            $q = SalesReportQuestion::fromTool($user, $tool, $args, $conversation->filters);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            if (isset($errors['period']) || isset($errors['metric']) || isset($errors['previous_position'])) {
                return $conversation->chat($question, $errors['question'][0], isset($errors['period']));
            }
            throw $exception;
        }
        $snapshot = in_array($q->group, ['stock', 'debt'], true);
        $shifts = $snapshot ? new Collection : $this->reports->shifts($user, $q->from, $q->to, $q->stallId, $q->slot);
        $filters = [
            'from' => $q->from->toDateString(), 'to' => $q->to->toDateString(),
            'stall_id' => $q->stallId, 'slot' => $q->slot?->value,
        ];
        $plan = $filters + [
            'group' => $q->group, 'metric' => $q->metric, 'ascending' => $q->ascending, 'ranked' => $q->ranked,
            'limit' => $q->limit, 'product' => $q->product, 'unit' => $q->unit, 'customer' => $q->customer,
        ];
        $result = [
            'kind' => 'report',
            'filters' => $plan,
            'tool' => $tool,
            'scope' => $q->scope,
            'slot' => $q->slot?->label() ?? 'Tất cả ca',
            'metric' => match ($q->metric) {
                'stock_qty' => 'Tồn kho hiện tại', 'debt_balance' => 'Dư nợ hiện tại',
                default => SalesReportQuestion::METRICS[$q->metric],
            },
            'title' => match ($q->group) {
                'product' => 'Theo sản phẩm', 'customer' => 'Theo khách hàng',
                'stock' => 'Theo sản phẩm', 'debt' => 'Theo khách hàng',
                'stall' => 'Theo vựa', 'day' => 'Theo ngày', 'slot' => 'Theo loại ca',
                default => 'Tổng kết bán hàng',
            },
            'open_shifts' => $shifts->filter(fn (Shift $s): bool => $s->isOpen())->count(),
            'as_of' => MarketTime::now()->format('H:i d/m/Y'),
            'source' => route('crm.reports.stall-revenue', array_filter($filters), false),
        ];
        $summary = [];
        $rows = [];
        $warnings = [];
        if ($q->group === 'stock') {
            [$rows, $result['source']] = $this->stock($user, $q);
        } elseif ($q->group === 'debt') {
            [$rows, $result['source']] = $this->debt($user, $q);
            $summary['debt_balance'] = array_sum(array_column($rows, 'debt_balance'));
        } elseif ($q->group === 'product') {
            foreach ($this->reports->byProductWithOrders($shifts->modelKeys()) as $p) {
                if (($q->productId !== null && $p['product_id'] !== $q->productId)
                    || ($q->product !== null && VietText::fold($p['product_name']) !== $q->product)) {
                    continue;
                }
                $unit = trim($p['base_unit']);
                if ($q->unit && VietText::fold($unit) !== VietText::fold($q->unit)) {
                    continue;
                }
                $rows[] = [
                    'product_id' => $p['product_id'],
                    'label' => $p['product_name'], 'unit' => $unit, 'base_qty' => $p['base_qty'],
                    'orders_count' => $p['orders_count'],
                    'revenue' => $p['revenue'], 'profit' => $p['missing_bao_price'] ? null : $p['profit'],
                ];
            }
            if ($q->product && count($rows) > 1) {
                SalesReportQuestion::ask('Mình tìm thấy nhiều mặt hàng trùng tên khi bỏ dấu. Bạn xem bảng theo sản phẩm để đối chiếu nhé.');
            }
            if ($q->product && $rows === []) {
                SalesReportQuestion::ask('Mình chưa thấy “'.$q->product.'” trong các mặt hàng đã bán theo bộ lọc này. Bạn kiểm tra lại tên hàng, ngày bán hoặc vựa nhé.');
            }
        } elseif ($q->group === 'customer') {
            foreach ($this->reports->byCustomer($shifts->modelKeys()) as $c) {
                $rows[] = [
                    'label' => $c['customer_name'], 'revenue' => $c['revenue'],
                    'orders_count' => $c['orders_count'], 'new_debt' => $c['new_debt'],
                ];
            }
        } else {
            $report = $this->reports->summarize($shifts, $q->from, $q->to);
            $totals = $report['totals'];
            if ($totals['lots_missing_bao_price'] > 0) {
                $totals['profit'] = $totals['net_profit'] = null;
                if (in_array($q->metric, ['profit', 'net_profit'], true)) {
                    $warnings[] = 'Thiếu giá cho lái. Chưa thể tính đủ lợi nhuận.';
                }
            }
            $summary = array_intersect_key($totals, array_flip([$q->metric, 'orders_count', 'revenue', 'collected', 'new_debt']));
            if ($q->group !== 'summary') {
                [$column, $items] = match ($q->group) {
                    'day' => ['date', $report['by_day']],
                    'slot' => ['label', $report['by_slot']],
                    'stall' => ['stall_name', $report['by_stall']],
                    default => throw new \LogicException('Nhóm báo cáo không hợp lệ.'),
                };
                foreach ($items as $item) {
                    $label = $item[$column];
                    if ($q->group === 'day') {
                        $label = implode('/', array_reverse(explode('-', $label)));
                    }
                    $rows[] = [
                        'label' => $label, 'revenue' => $item['revenue'], 'orders_count' => $item['orders_count'],
                        $q->metric => in_array($q->metric, ['profit', 'net_profit'], true) && $item['lots_missing_bao_price']
                            ? null : $item[$q->metric],
                    ];
                }
            }
        }
        $sections = [];
        $positions = [];
        $groups = [];
        $quantity = in_array($q->metric, ['base_qty', 'stock_qty'], true);
        foreach ($rows as $row) {
            $unit = $quantity ? $row['unit'] : '';
            $groups[mb_strtolower($unit)][] = $row;
        }
        if (count($groups) > 1) {
            $warnings[] = 'Đã tách thứ hạng theo đơn vị gốc. Không cộng hay so sánh khác đơn vị.';
        }
        foreach ($groups as $data) {
            $known = array_values(array_filter($data, fn (array $r) => $r[$q->metric] !== null));
            $missing = count($data) - count($known);
            if ($missing > 0) {
                $warnings[] = $missing.' dòng thiếu giá cho lái được loại khỏi xếp hạng lợi nhuận.';
            }
            if ($q->group !== 'day' || $q->ranked) {
                usort($known, static function (array $a, array $b) use ($q): int {
                    $cmp = $a[$q->metric] <=> $b[$q->metric];

                    return ($q->ascending ? $cmp : -$cmp) ?: strcmp($a['label'], $b['label']);
                });
            }
            $limit = $q->limit ?? 100;
            $visible = array_slice($known, 0, $limit);
            if ($q->group === 'product') {
                foreach ($visible as $index => $row) {
                    $positions[$index + 1][] = $row['product_id'];
                    unset($visible[$index]['product_id']);
                }
            }
            $sections[] = [
                'unit' => $quantity ? $data[0]['unit'] : null,
                'quantity' => $quantity ? Qty::num(array_sum(array_map(Qty::milli(...), array_column($data, $q->metric)))) : null,
                'count' => count($known),
                'rows' => $visible,
            ];
        }
        if ($snapshot && ! $rows) {
            $warnings[] = $q->group === 'stock' ? 'Mình chưa thấy hàng tồn khớp bộ lọc này.' : 'Hiện chưa có khách nào còn nợ trong phạm vi bạn chọn.';
        } elseif (! $snapshot && ($shifts->isEmpty() || (in_array($q->group, ['product', 'customer'], true) && ! $rows))) {
            $warnings[] = 'Mình chưa thấy dữ liệu bán hàng phù hợp. Bạn có thể thử đổi khoảng ngày hoặc vựa.';
        }

        // Chỉ CRM giải mã vị trí đã hiển thị. Không gửi mã sản phẩm hoặc thứ hạng sang dịch vụ AI.
        $period = isset($args['period']) ? array_intersect_key($args, array_flip(['period', 'days', 'from', 'to']))
            : ($conversation->filters['report_period'] ?? null);
        $result['context'] = $conversation->reportContext($plan + ['product_id' => $q->productId, 'positions' => $positions, 'report_period' => $period]);

        return $result + ['summary' => $summary, 'sections' => $sections, 'warnings' => $warnings];
    }

    /** @return array{list<array<string,mixed>>, string} */
    private function stock(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'stock'), 403);
        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($q->productId, fn ($b, $id) => $b->where('product_id', $id))
            ->when($q->product !== null, fn ($b) => $b->whereHas('product', fn ($p) => $p->where('search_name', $q->product)))
            ->when($q->product === null, fn ($b) => $b->where('remaining_qty', '>', 0))
            ->with('product:id,name,base_unit')
            ->selectRaw('product_id, SUM(remaining_qty) AS remaining')
            ->groupBy('product_id')->get();
        $rows = [];
        $filter = ['stall_id' => $q->stallId];
        foreach ($lots as $lot) {
            $product = $lot->product;
            if (! $product || ($q->unit && VietText::fold($product->base_unit) !== VietText::fold($q->unit))) {
                continue;
            }
            if ($q->product) {
                $filter += ['product_id' => $product->id, 'include_empty' => 1];
            }
            $rows[] = ['label' => $product->name, 'unit' => $product->base_unit, 'stock_qty' => Qty::num(Qty::milli($lot->getAttribute('remaining')))];
        }
        if ($q->product && count($rows) !== 1) {
            SalesReportQuestion::ask('Mình chưa tìm được đúng mặt hàng trong kho. Bạn kiểm tra lại tên hàng, đơn vị và vựa nhé.');
        }

        return [$rows, route('crm.stock.index', array_filter($filter), false)];
    }

    /** @return array{list<array<string,mixed>>, string} */
    private function debt(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'customers'), 403);
        $customers = CrmAccess::scope(Customer::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($q->customer !== null, fn ($b) => $b->where('search_name', $q->customer), fn ($b) => $b->where('debt_balance', '>', 0))
            ->with('stall:id,code')->get(['id', 'name', 'stall_id', 'debt_balance']);
        if ($q->customer && $customers->count() !== 1) {
            SalesReportQuestion::ask('Bạn cho mình tên đầy đủ của khách và mã vựa để mình tra đúng dư nợ nhé.');
        }
        $rows = [];
        foreach ($customers as $customer) {
            $rows[] = ['label' => $customer->name.' · '.$customer->stall->code, 'debt_balance' => $customer->debt_balance];
        }
        $source = $q->customer ? route('crm.customers.show', $customers->firstOrFail()->id, false)
            : route('crm.customers.index', array_filter(['stall_id' => $q->stallId, 'include_inactive' => 1, 'owing' => 1]), false);

        return [$rows, $source];
    }
}
