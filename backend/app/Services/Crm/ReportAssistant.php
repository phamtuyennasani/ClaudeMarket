<?php

namespace App\Services\Crm;

use App\Models\BusinessMemory;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use App\Services\Crm\Analytics\SemanticQueryEngine;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
        // Trình duyệt chỉ gửi X-Mam-Brief khi hiển thị được lời đáp kèm bảng.
        $mind = $withBrief && AssistantReasoning::enabled() && ! $receipt && $image === null ? new AssistantReasoning : null;
        $page = AssistantAgentTools::copilot() && $page && ! $receipt && $image === null
            ? AssistantReadSession::run($user, ['page_context'], fn (User $actor) => AssistantPage::resolve($actor, $page)) : [];
        $answer = $this->resolve($user, $config, $question, $conversation, $image, $receipt, $started, $progress, $brief, $page, $mind);
        // Lượt suy luận đã tự viết lời đáp thì không cần lượt nhận xét bằng mã tạm.
        $answer = $brief && ! isset($answer['brief']) ? $brief->finish($answer, $user, $this->ai, $config, $started, $progress) : $answer;
        // Lượt đọc ảnh hoặc lập phiếu không dùng lịch sử, và nội dung dán thường dài.
        if ($receipt || $image !== null || ! isset($answer['context']) || ! AssistantAgentTools::enabled()) {
            return $answer;
        }
        $after = AssistantConversation::resume($user, $config, $answer['context']);
        if (! $after->messages) {
            // chat() đã tự ghi lượt của mình. Các kết quả khác chỉ giữ câu hỏi và một ghi chú không có số liệu.
            $answer['context'] = $after->withTurn($conversation->messages, $question, $answer);
        }

        return $answer;
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  array<string,mixed>  $page
     * @return array<string,mixed>
     */
    private function resolve(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, #[\SensitiveParameter] ?string $image, bool $receipt, float $started, ?Closure $progress, ?AssistantBrief $brief, array $page, ?AssistantReasoning $mind = null): array
    {
        $kinds = [];
        if (AssistantAgentTools::enabled() && ! $receipt && $image === null && $user->isOwner()) {
            $kinds = AssistantReadSession::run($user, ['memory_types'], static function (User $actor) {
                AssistantTools::authorize($actor, 'business_memory');

                return ['keys' => BusinessMemory::query()->where('user_id', $actor->id)->distinct()->pluck('kind')->all()];
            })['keys'];
        }
        // Tên hàng và vựa thật để AI hiểu cách gõ tắt, gõ liền, thiếu dấu. Lượt đọc ảnh và lập phiếu không dùng.
        $aware = AssistantVocabulary::enabled() && AssistantAgentTools::enabled() && ! $receipt && $image === null;
        // Vector của câu hỏi được lấy trước khi mở phiên đọc, để không giữ giao dịch trong lúc chờ dịch vụ.
        $vector = $aware ? MamVectors::query($question) : null;
        $known = $aware
            ? AssistantReadSession::run($user, ['vocabulary'], static function (User $actor) use ($question, $conversation, $vector): array {
                // Thẻ hiểu biết khớp câu hỏi, hoặc khớp câu ngay trước khi đây là câu hỏi nối tiếp.
                $asked = array_column(array_filter($conversation->messages, static fn (array $m): bool => $m['role'] === 'user'), 'content');

                return AssistantVocabulary::for($actor) + [
                    'cards' => MamCards::recall($actor, $question, end($asked) ?: null, $vector),
                    'examples' => MamExamples::recall($actor, $question, $vector),
                    'handbook' => AssistantKnowledge::handbook($actor, $question, $vector),
                ];
            }) : [];
        $mind?->frame(MamCards::frame($known['cards'] ?? []) + AssistantKnowledge::frame($known['handbook'] ?? []));
        [$tool, $args] = $this->ai->respond($user, $config, $question, $conversation, $image, $receipt, $kinds, $progress, $page, $mind !== null, $known);
        if ($tool === 'crm_outlook') {
            // Dự báo cũng là một bảng đọc: AI được xem ước tính của CRM rồi mới trả lời, và có thể tra thêm.
            return $mind
                ? $this->reason($user, $config, $question, $conversation, [[$tool, $args]], $started, $progress, $brief, $page, $mind, $kinds, $known)
                : AssistantReadSession::run($user, [$tool], fn (User $actor) => app(MamOutlook::class)->run($actor, $args, $conversation));
        }
        if ($tool === 'crm_schedule' && AssistantSchedule::enabled()) {
            return AssistantReadSession::run($user, ['crm_schedule'], static fn (User $actor) => AssistantSchedule::suggest($actor, $args, $conversation));
        }
        if ($tool === 'crm_guide' && AssistantKnowledge::enabled()) {
            return AssistantKnowledge::answer($user, $conversation, $args['query'], $question, $this->ai, $config, $started, $progress, $args['related']??[]);
        }
        if ($tool === 'crm_investigate') {
            try {
                $found = $this->investigation->run($user, $args, $conversation, $config, $started, $progress, $brief);
            } catch (ValidationException $error) {
                if (isset($error->errors()['period'])) {
                    return $conversation->chat($question, $error->errors()['question'][0], true);
                }
                throw $error;
            }

            return $mind ? $this->conclude($user, $config, $question, $conversation, $found, $started, $progress, $page, $mind, $kinds) : $found;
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
                return ['kind' => 'chat', 'message' => 'Mình chỉ hỗ trợ công việc trong CRM thôi nhé. Mình có thể giúp bạn xem doanh số hoặc tìm mặt hàng bán chạy.', 'context' => $conversation->reportContext($conversation->filters), 'miss' => 'outside'];
            }
            $message = trim($args['message'] ?? '');
            if ($message === '') {
                ReportTools::invalid('Chưa có nội dung phản hồi.');
            }

            $reply = $conversation->chat($question, $message);
            if ($args['topic'] === 'clarification') {
                $reply['miss'] = 'clarify';
            }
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
        if ($mind && ($tool === 'crm_read_plan' || AssistantAgentTools::readable($tool))) {
            return $this->reason($user, $config, $question, $conversation, $steps, $started, $progress, $brief, $page, $mind, $kinds, $known);
        }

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
     * Đọc, cho AI xem kết quả thật, rồi đọc tiếp nếu còn thiếu. Mỗi vòng mở một giao dịch chỉ đọc riêng
     * và không giữ kết nối trong lúc chờ AI. AI chỉ được cấp công cụ đọc và crm_answer.
     *
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  list<array{string,array<string,mixed>}>  $steps
     * @param  array<string,mixed>  $page
     * @param  list<string>  $kinds
     * @param  array<string,mixed>  $known
     * @return array<string,mixed>
     */
    private function reason(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, array $steps, float $started, ?Closure $progress, ?AssistantBrief $brief, array $page, AssistantReasoning $mind, array $kinds, array $known = []): array
    {
        $unmatched = $missed = $learned = null;
        $similar = [];
        $cursor = $conversation;
        $results = $contexts = $applied = [];
        $text = $next = null;
        $round = 0;
        $force = false;
        $steps = $mind->fresh($steps);
        while (true) {
            if ($steps) {
                $first = ++$round === 1;
                $out = AssistantReadSession::run($user, array_column($steps, 0), function (User $actor) use ($question, $config, $steps, $brief, $page, $mind, $first, $cursor, $missed) {
                    $mind->guard($actor);
                    $brief?->guard($actor);
                    $done = [];
                    foreach ($steps as [$name, $params]) {
                        if ((! $first || count($steps) > 1) && ! AssistantAgentTools::reads($name)) {
                            ReportTools::invalid();
                        }
                        $used = [];
                        try {
                            $args = $params;
                            if (! in_array($name, ['open_crm', 'crm_lookup', 'current_record', 'crm_outlook'], true)) {
                                [$args, $used] = AssistantBusinessMemory::apply($actor, $name, $params);
                            }
                            $answer = $this->read($actor, $question, $name, $args, $cursor, $brief, $page);
                        } catch (ValidationException $error) {
                            $kind = $error->errors()['unmatched'][0] ?? null;
                            // Vòng đầu giữ cách hỏi lại như cũ, trừ khi chỉ là tên chưa khớp: khi đó AI được xem các tên gần giống rồi tra lại.
                            if ($first && $kind === null) {
                                throw $error;
                            }
                            $done[] = [$name, $params, null, $error->errors()['question'][0] ?? 'Chưa tra được mục này.', [],
                                $kind === null ? [] : AssistantVocabulary::candidates($actor, $kind, $params), $first ? $error : null];

                            continue;
                        } catch (HttpExceptionInterface $error) {
                            if ($first || ! in_array($error->getStatusCode(), [403, 404], true)) {
                                throw $error;
                            }
                            $done[] = [$name, $params, null, 'Người dùng không có quyền xem hoặc không tìm thấy mục này.', []];

                            continue;
                        }
                        if ($answer['kind'] === 'chat') {
                            if ($first) {
                                return ['ask' => $answer + ['applied' => $used]];
                            }
                            $done[] = [$name, $params, null, $answer['message'], []];

                            continue;
                        }
                        $brief?->collect($answer);
                        // Bước refine của vòng sau tham chiếu bảng gần nhất, như kế hoạch nhiều bước.
                        if ($answer['kind'] !== 'lookup' || $name === 'query_analytics' || ($name === 'crm_lookup' && ! $cursor->filters && AssistantAgentTools::copilot())) {
                            $cursor = AssistantConversation::resume($actor, $config, $answer['context']);
                        }
                        // Lượt tra lại sau một tên chưa khớp: ghi nhận đối tượng duy nhất vừa khớp để học cách gọi.
                        $done[] = [$name, $params, $answer, null, $used, [], null, ! $first && $missed ? MamCards::subject($actor, $missed[0], $params) : null];
                    }

                    return ['done' => $done, 'cursor' => $cursor];
                });
                if (isset($out['ask'])) {
                    return $out['ask'];
                }
                $cursor = $out['cursor'];
                foreach ($out['done'] as $item) {
                    [$name, $params, $answer, $error, $used] = $item;
                    array_push($applied, ...$used);
                    if ($answer === null) {
                        $mind->failed($name, $params, $error, $item[5] ?? []);
                        if ($unmatched === null && isset($item[6])) {
                            $unmatched = $item[6];
                            $similar = $item[5];
                            $kind = $unmatched->errors()['unmatched'][0];
                            $missed = is_string($params[$kind] ?? null) ? [$kind, $params[$kind]] : null;
                        }

                        continue;
                    }
                    if ($missed && isset($item[7])) {
                        $learned = [$missed[0], $missed[1], $item[7]];
                    }
                    $mind->observe($name, $params, $answer);
                    $contexts[] = $answer['context'];
                    unset($answer['context']);
                    $results[] = $answer;
                }
            }
            if ($round === 1 && $steps && ! $unmatched && count($results) === count($steps)) {
                // Lượt đầu tra được ngay: giữ lại cách tra để làm câu hỏi mẫu nếu người dùng đánh giá là hữu ích.
                MamUsage::current()?->remember($question, $steps);
            }
            $left = (int) floor(AssistantReasoning::DEADLINE - (hrtime(true) / 1e9 - $started));
            if ($left < AssistantReasoning::MIN_SECONDS) {
                break;
            }
            $more = ! $force && $round < AssistantReasoning::READ_ROUNDS && $mind->count() < AssistantReasoning::MAX_TABLES
                && $left >= 3 * AssistantReasoning::MIN_SECONDS;
            $progress?->__invoke('reason');
            try {
                [$tool, $args] = $this->ai->reflect($user, $config, $mind->payload($question, $more ? AssistantReasoning::READ_ROUNDS - $round : 0),
                    $conversation, $cursor, $kinds, $page, $more, min(AssistantReasoning::CALL_SECONDS, $left), $progress, $known);
            } catch (HttpResponseException|ValidationException $error) {
                // Bảng đã tra vẫn được trả về. Không ghi lời nhắc hay phản hồi vào log. Lý do là câu CRM viết sẵn, không chứa dữ liệu.
                $why = $error instanceof ValidationException ? ($error->errors()['tool'][0] ?? null) : null;
                logger()->notice('mam.reason.unavailable', ['type' => $error::class, 'round' => $round, 'why' => $why]);
                if ($why !== null && $more) {
                    // AI xin đọc thêm bằng lời gọi sai. Cho một lượt cuối chỉ để trả lời bằng những gì đã có.
                    $force = true;
                    $steps = [];

                    continue;
                }
                break;
            }
            if ($tool === 'crm_answer') {
                $text = AssistantReasoning::clean($args['text']);
                $next = AssistantReasoning::suggestion($args['next'] ?? null);
                break;
            }
            $steps = $more ? $mind->fresh($tool === 'crm_read_plan' ? $args['steps'] : [[$tool, $args]]) : [];
            if (! $steps) {
                if ($force) {
                    break;
                }
                // AI xin lại bảng đã có. Yêu cầu trả lời bằng những gì đã đọc.
                $force = true;

                continue;
            }
            $progress?->__invoke('reading');
        }
        // Quyền có thể đã đổi trong lúc chờ AI.
        AssistantReadSession::run($user, ['reason_finish'], static function (User $actor) use ($mind) {
            $mind->guard($actor);

            return [];
        });
        if (! $results && $unmatched) {
            // Không tra được bảng nào vì tên chưa khớp. AI nêu được các tên gần giống thì trả lời bằng lời đó, không thì hỏi lại như cũ.
            if ($text === null) {
                if (! $similar) {
                    throw $unmatched;
                }
                // AI không trả lời được thì CRM tự nêu các tên gần giống, người dùng chỉ cần chọn chứ không phải đoán cách gõ.
                SalesReportQuestion::ask(rtrim(explode('. ', $unmatched->errors()['question'][0])[0], '.')
                    .'. Có thể bạn muốn nói: '.implode('; ', array_slice($similar, 0, 5)).'. Bạn nhắn lại đúng tên giúp mình nhé.');
            }

            return $conversation->chat($question, $text) + ['miss' => 'asked'];
        }
        $answer = count($results) === 1
            ? $results[0] + ['context' => $contexts[0]]
            : ['kind' => 'batch', 'results' => $results, 'context' => $cursor->reportContext($cursor->filters)];
        $answer['applied'] = array_values(array_unique($applied));
        if ($text !== null) {
            if ($learned) {
                // Mầm đã dò ra đúng đối tượng và trả lời được: nhớ cách gọi này cho lần sau.
                MamUsage::current()?->learned(MamCards::learn($question, ...$learned));
            }
            $answer['brief'] = ['source' => 'ai', 'text' => $text, 'next' => $next, 'notes' => $mind->notes($text), 'reasoned' => true];
        } else {
            $answer['miss'] = 'no_answer';
        }

        return $answer;
    }

    /**
     * Lượt đọc kết quả cho việc CRM đã tự tra xong, như điều tra nguyên nhân. AI xem các bảng thật rồi viết kết luận,
     * không được tra thêm. Lượt này hỏng thì trả nguyên kết quả để lời nhận xét cũ lo phần còn lại.
     *
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  array<string,mixed>  $found
     * @param  array<string,mixed>  $page
     * @param  list<string>  $kinds
     * @return array<string,mixed>
     */
    private function conclude(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, array $found, float $started, ?Closure $progress, array $page, AssistantReasoning $mind, array $kinds): array
    {
        $tables = $found['kind'] === 'batch' ? $found['results'] : [$found];
        $left = (int) floor(AssistantReasoning::DEADLINE - (hrtime(true) / 1e9 - $started));
        if (! $tables || $left < AssistantReasoning::MIN_SECONDS) {
            return $found;
        }
        $check = static function (User $actor) use ($mind) {
            $mind->guard($actor);

            return [];
        };
        AssistantReadSession::run($user, ['reason_start'], $check);
        foreach ($tables as $table) {
            $mind->observe('crm_investigate', [], $table);
        }
        $trail = $found['investigation'] ?? [];
        $mind->frame(['investigation' => array_filter([
            'stop' => $trail['stop'] ?? null, 'missing' => ($trail['missing'] ?? []) ?: null,
            // Bảng CRM chọn là bằng chứng chính, E3 của lượt điều tra là T3 ở đây.
            'highlight' => isset($trail['highlight']) ? 'T'.substr((string) $trail['highlight'], 1) : null,
            'applied' => ($found['applied'] ?? []) ?: null,
        ])]);
        $progress?->__invoke('reason');
        try {
            [$tool, $args] = $this->ai->reflect($user, $config, $mind->payload($question, 0), $conversation, $conversation, $kinds, $page, false,
                min(AssistantReasoning::CALL_SECONDS, $left), $progress);
        } catch (HttpResponseException|ValidationException $error) {
            logger()->notice('mam.reason.unavailable', ['type' => $error::class, 'round' => 0]);

            return $found;
        }
        AssistantReadSession::run($user, ['reason_finish'], $check);
        $text = $tool === 'crm_answer' ? AssistantReasoning::clean($args['text']) : null;
        if ($text !== null) {
            $found['brief'] = ['source' => 'ai', 'text' => $text, 'next' => AssistantReasoning::suggestion($args['next'] ?? null),
                'notes' => $mind->notes($text), 'reasoned' => true];
        }

        return $found;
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
        if ($tool === 'crm_outlook') {
            return app(MamOutlook::class)->run($user, $args, $conversation);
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
            [$rows, $result['source'], $notes] = $this->stock($user, $q);
            array_push($warnings, ...$notes);
        } elseif ($q->group === 'debt') {
            [$rows, $result['source'], $notes] = $this->debt($user, $q);
            array_push($warnings, ...$notes);
            $summary['debt_balance'] = array_sum(array_column($rows, 'debt_balance'));
        } elseif ($q->group === 'product') {
            // Vị trí trong bảng trước đã trỏ đúng một mã hàng. Chỉ so tên khi người dùng tự gõ tên.
            $named = $q->product !== null && $q->productId === null ? AssistantNames::products($q->product) : null;
            foreach ($this->reports->byProductWithOrders($shifts->modelKeys()) as $p) {
                if (($q->productId !== null && $p['product_id'] !== $q->productId)
                    || ($named !== null && ! in_array($p['product_id'], $named['ids'], true))) {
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
            if ($named !== null && $rows) {
                $note = AssistantNames::note('mặt hàng', $q->product, count($rows), $named['exact'], $rows[0]['label']);
                if ($note !== null) {
                    $warnings[] = $note;
                }
            }
            if ($q->product && $rows === []) {
                SalesReportQuestion::ask('Mình chưa thấy “'.$q->product.'” trong các mặt hàng đã bán theo bộ lọc này. Bạn kiểm tra lại tên hàng, ngày bán hoặc vựa nhé.', 'product');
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

    /** @return array{list<array<string,mixed>>, string, list<string>} */
    private function stock(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'stock'), 403);
        $named = $q->product !== null && $q->productId === null ? AssistantNames::products($q->product) : null;
        if ($named !== null && ! $named['ids']) {
            SalesReportQuestion::ask('Mình chưa thấy mặt hàng nào có tên gần với “'.$q->product.'”. Bạn kiểm tra lại tên hàng nhé.', 'product');
        }
        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($q->productId, fn ($b, $id) => $b->where('product_id', $id))
            ->when($named !== null, fn ($b) => $b->whereIn('product_id', $named['ids']))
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
            $rows[] = ['label' => $product->name, 'unit' => $product->base_unit, 'stock_qty' => Qty::num(Qty::milli($lot->getAttribute('remaining'))), 'id' => $product->id];
        }
        if ($named !== null) {
            // Mặt hàng có trong danh mục nhưng chưa có lô nào ở phạm vi này: trả lời là tồn 0, không bắt người dùng xem lại tên.
            $missing = Product::query()->whereKey(array_diff($named['ids'], array_column($rows, 'id')))->where('is_active', true)->orderBy('name')->get(['id', 'name', 'base_unit']);
            foreach ($missing as $product) {
                if (! $q->unit || VietText::fold($product->base_unit) === VietText::fold($q->unit)) {
                    $rows[] = ['label' => $product->name, 'unit' => $product->base_unit, 'stock_qty' => 0, 'id' => $product->id];
                }
            }
        }
        if ($q->product && $rows === []) {
            SalesReportQuestion::ask('Mình chưa tìm được đúng mặt hàng trong kho. Bạn kiểm tra lại tên hàng, đơn vị và vựa nhé.', 'product');
        }
        // Chỉ dẫn tới trang tồn của một mặt hàng khi kết quả đúng một dòng.
        if ($q->product && count($rows) === 1) {
            $filter += ['product_id' => $rows[0]['id'], 'include_empty' => 1];
        }
        $note = $named !== null && $rows ? AssistantNames::note('mặt hàng', $q->product, count($rows), $named['exact'], $rows[0]['label']) : null;
        $rows = array_map(static fn (array $row): array => array_diff_key($row, ['id' => true]), $rows);

        return [$rows, route('crm.stock.index', array_filter($filter), false), $note === null ? [] : [$note]];
    }

    /** @return array{list<array<string,mixed>>, string, list<string>} */
    private function debt(User $user, SalesReportQuestion $q): array
    {
        abort_unless(CrmAccess::canView($user, 'customers'), 403);
        $named = $q->customer === null ? null : AssistantNames::customers($user, $q->stallId, $q->customer);
        if ($named !== null && ! $named['ids']) {
            SalesReportQuestion::ask('Mình chưa thấy khách nào có tên gần với “'.$q->customer.'” trong phạm vi bạn được xem. Bạn kiểm tra lại tên hoặc mã vựa nhé.', 'customer');
        }
        $customers = CrmAccess::scope(Customer::query(), $user)
            ->when($q->stallId, fn ($b, $id) => $b->where('stall_id', $id))
            ->when($named !== null, fn ($b) => $b->whereKey($named['ids']), fn ($b) => $b->where('debt_balance', '>', 0))
            ->with('stall:id,code')->get(['id', 'name', 'stall_id', 'debt_balance']);
        $rows = [];
        foreach ($customers as $customer) {
            $rows[] = ['label' => $customer->name.' · '.$customer->stall->code, 'debt_balance' => $customer->debt_balance];
        }
        // Trùng tên thì liệt kê từng khách kèm vựa và dư nợ, không tự chọn thay người dùng.
        $source = $named !== null && $customers->count() === 1
            ? route('crm.customers.show', $customers->firstOrFail()->id, false)
            : route('crm.customers.index', array_filter(['stall_id' => $q->stallId, 'include_inactive' => 1, 'owing' => $named === null ? 1 : null]), false);
        $note = $named !== null && $rows ? AssistantNames::note('khách', $q->customer, count($rows), $named['exact'], $rows[0]['label']) : null;

        return [$rows, $source, $note === null ? [] : [$note]];
    }
}
