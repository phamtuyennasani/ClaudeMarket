<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Support\MarketTime;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Nhận một thao tác riêng hoặc nhiều lời gọi chỉ đọc. Kết quả nghiệp vụ luôn ở CRM. */
final class OpenAiToolClient
{
    /** @param array{base_url:string,model:string,key:string} $candidate */
    public function test(User $owner, #[\SensitiveParameter] array $candidate): void
    {
        abort_unless($owner->isOwner(), 403);
        try {
            $reply = $this->call($candidate, 'Cho biết tổng doanh thu hôm nay.', [], ReportTools::available($owner));
            [$tool, $args] = $reply;
            $today = MarketTime::today();
            $test = SalesReportQuestion::fromTool($owner, $tool, $args, []);
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['question'])) {
                throw $exception;
            }
            $detail = $exception->errors()['tool'][0] ?? 'Mô hình không xác định được báo cáo doanh thu hôm nay.';
            self::fail('API đã phản hồi nhưng lời gọi công cụ thử nghiệm không hợp lệ. '.$detail.' Cấu hình chưa thay đổi.');
        }
        if ($tool !== 'sales_summary' || $test->metric !== 'revenue' || ! $test->from->isSameDay($today)
            || ! $test->to->isSameDay($today) || $test->stallId !== null || $test->slot !== null) {
            self::fail('Kết nối được nhưng mô hình chọn sai công cụ trong lần thử. Hãy dùng mô hình hỗ trợ gọi hàm.');
        }
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @return array<string,mixed>
     */
    public function receiptAnswer(User $user, #[\SensitiveParameter] array $config, string $field, string $reply): array
    {
        // Không gửi lại ảnh, bản soạn, lịch sử hay kết quả CRM để đọc một câu trả lời.
        [, $args] = $this->call($config, $reply, [], AssistantTools::receiptAnswer($user, $field));
        if (count($args) !== 1) {
            return [];
        }
        if (isset($args['receipt_date']) && ! AssistantReceiptSource::validDate($args['receipt_date'])) {
            return [];
        }

        return $args;
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param list<string> $ruleKinds
     * @return array{string, array<string, mixed>}
     */
    public function respond(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, #[\SensitiveParameter] ?string $image = null, bool $receipt = false, array $ruleKinds = []): array
    {
        // Chỉ mô tả bộ lọc của báo cáo trước, không kèm tên hàng, tên khách, mã vựa hay kết quả.
        $previous = $conversation->filters;
        $context = array_intersect_key($previous, array_flip(['group', 'metric', 'from', 'to', 'slot', 'limit', 'ascending']));
        if (isset($previous['group'])) {
            $context['tool'] = array_search($previous['group'], ReportTools::GROUPS, true);
        }
        foreach (['stall_id', 'customer', 'product', 'unit'] as $key) {
            if (isset($previous[$key])) {
                $context['has_'.$key] = true;
            }
        }

        if (isset($previous['analysis']) && config('market.mam_v2')) {
            $context['analysis'] = array_intersect_key($previous['analysis'], array_flip([
                'group', 'metrics', 'period', 'from', 'to', 'days', 'compare', 'target_days', 'limit',
            ]));
        }
        if ($ruleKinds) {
            $context['saved_rules'] = $ruleKinds;
        }
        $admin = AssistantTools::available($user);
        if ($receipt || $image !== null) {
            AssistantTools::authorize($user, 'receipt_create');

            return $this->call($config, $question, [], ['receipt_create' => $admin['receipt_create']], [], $image);
        }
        $tools = $admin + ReportTools::available($user, config('market.mam_v2') || ($previous['group'] ?? null) === 'product');

        $tools = AssistantAgentTools::extend($user, $tools, $previous);
        if (isset($tools['restock_draft']) && in_array('restock_days', $ruleKinds, true)) {
            $tools['restock_draft']['function']['parameters']['required'] = [];
        }

        return $this->call($config, $question, $context, $tools, $conversation->messages);
    }

    /**
     * @param array{base_url:string,model:string,key:string} $config
     * @param list<array<string,mixed>> $signals
     * @param array<string,array<string,mixed>> $tools
     * @return array{string,array<string,mixed>}
     */
    public function nextRead(#[\SensitiveParameter] array $config, array $signals, array $tools, int $timeout): array
    {
        return $this->call($config, json_encode(['observations' => $signals], JSON_THROW_ON_ERROR), [], $tools,
            instruction: AssistantVoice::INVESTIGATE, timeout: $timeout);
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  array<string, mixed>  $context
     * @param  array<string, array<string, mixed>>  $tools
     * @param  list<array{role:string,content:string}>  $history
     * @return array{string, array<string, mixed>}
     */
    private function call(
        #[\SensitiveParameter] array $config,
        string $question,
        array $context,
        array $tools,
        array $history = [],
        #[\SensitiveParameter] ?string $image = null,
        ?string $instruction = null,
        ?int $timeout = null,
    ): array {
        if ($config['key'] === '' || $config['model'] === '') {
            self::fail('Chủ CRM cần kết nối dịch vụ AI trong Cài đặt trước khi tra cứu.', 503);
        }
        $baseUrl = ReportAiSettings::normalize($config['base_url']);
        $options = ReportAiSettings::transport($baseUrl);
        $system = $instruction ?? AssistantVoice::prompt($tools, $context, $history !== []);
        $content = $image === null ? $question : [
            ['type' => 'text', 'text' => $question],
            ['type' => 'image_url', 'image_url' => ['url' => $image]],
        ];
        try {
            $response = Http::acceptJson()->asJson()->withToken($config['key'])->withOptions($options)
                ->connectTimeout(5)->timeout($timeout ?? ($image === null ? 42 : 85))->post($baseUrl.'/chat/completions', [
                    'model' => $config['model'],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ...$history,
                        ['role' => 'user', 'content' => $content],
                    ],
                    'tools' => array_values($tools),
                    'tool_choice' => 'required',
                    'stream' => false,
                ]);
        } catch (ConnectionException|\InvalidArgumentException|GuzzleException) {
            self::fail('Không kết nối được dịch vụ AI. Hãy thử lại sau.');
        }
        if (! $response->successful()) {
            self::fail(match ($response->status()) {
                401,403 => 'API key không hợp lệ hoặc không được phép sử dụng mô hình này.',
                402 => 'Tài khoản dịch vụ AI không đủ hạn mức.',
                429 => 'Dịch vụ AI đang giới hạn lượt gọi. Vui lòng thử lại sau.',
                400,404,422 => $image !== null ? 'Dịch vụ AI không nhận ảnh này. Hãy thử dán tin nhắn hoặc dùng model hỗ trợ ảnh và gọi công cụ.' : 'Dịch vụ AI từ chối cấu hình. Kiểm tra tên mô hình và khả năng gọi công cụ.',
                default => 'Dịch vụ AI tạm thời chưa phản hồi. Hãy thử lại sau.',
            });
        }
        $choice = $response->json('choices.0');
        $message = $choice['message'] ?? null;
        if (! is_array($message) || ($message['role'] ?? 'assistant') !== 'assistant' || isset($message['function_call'])) {
            self::fail('Phản hồi của dịch vụ AI không hợp lệ. Hãy thử lại.');
        }
        $calls = $message['tool_calls'] ?? [];
        // Nếu đồng thời có lời gọi hàm và văn bản, chỉ sử dụng lời gọi đã kiểm tra.
        $allowPlan = isset($tools['crm_read_plan']);
        if (! is_array($calls) || ! array_is_list($calls) || ! $calls || count($calls) > ($allowPlan ? AssistantAgentTools::MAX_READS : 1)
            || ! in_array($choice['finish_reason'] ?? 'tool_calls', ['tool_calls', 'stop'], true)) {
            self::fail('Mình chưa nhận được kế hoạch hợp lệ. Bạn thử chia yêu cầu thành các nhóm nhỏ hơn nhé.');
        }

        $steps = [];
        foreach ($calls as $call) {
            if (! is_array($call) || ($call['type'] ?? '') !== 'function') {
                ReportTools::invalid();
            }
            [$name, $args] = self::parse($call, $tools);
            if ($name === 'crm_read_plan') {
                if (count($calls) !== 1) {
                    ReportTools::invalid();
                }
                foreach ($args['steps'] as $step) {
                    $tool = $step['tool'];
                    unset($step['tool']);
                    self::check($tools, $tool, $step);
                    $steps[] = [$tool, $step];
                }
            } else {
                $steps[] = [$name, $args];
            }
        }
        if (count($steps) === 1) {
            return $steps[0];
        }

        // Xác minh toàn bộ kế hoạch trước truy vấn đầu tiên. Không nhận cả lệnh ghi lẫn đọc.
        $seen = [];
        foreach ($steps as [$tool, $params]) {
            if (! $allowPlan || ! AssistantAgentTools::readable($tool)) {
                self::fail('Mình chỉ ghép các lượt tra cứu. Bạn tách thao tác cần duyệt thành một tin riêng nhé.');
            }
            ksort($params);
            $key = $tool.json_encode($params, JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) {
                self::fail('Mình nhận được truy vấn trùng lặp. Bạn thử nhắn lại nhé.');
            }
            $seen[$key] = true;
        }

        return ['crm_read_plan', ['steps' => $steps]];
    }

    /** @param array<string,mixed> $call
     * @param array<string,array<string,mixed>> $tools
     * @return array{string,array<string,mixed>}
     */
    private static function parse(array $call, array $tools): array
    {
        $name = $call['function']['name'] ?? null;
        $json = $call['function']['arguments'] ?? null;
        if (! is_string($name)) {
            ReportTools::invalid('Thiếu tên công cụ.');
        }
        if (! is_string($json) || strlen($json) > ($name === 'receipt_create' ? 196608 : 24576)) {
            ReportTools::invalid(is_array($json) ? 'Tham số được trả về dưới dạng đối tượng.' : 'Thiếu tham số hoặc vượt giới hạn kích thước.');
        }
        try {
            $args = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            ReportTools::invalid('Chuỗi tham số không phải JSON hợp lệ.');
        }
        if (! is_array($args)) {
            ReportTools::invalid('Tham số phải là một đối tượng JSON.');
        }
        self::check($tools, $name, $args);

        return [$name, $args];
    }

    /** @param array<string,array<string,mixed>> $tools
     * @param array<string,mixed> $args
     */
    private static function check(array $tools, string $name, array $args): void
    {
        if (isset($tools[$name]) && ! isset(ReportTools::GROUPS[$name])) {
            AssistantTools::check($tools[$name]['function']['parameters'], $args);
        } else {
            ReportTools::validate($tools, $name, $args);
        }
    }

    private static function fail(string $message, int $status = 502): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], $status)->header('Cache-Control', 'private, no-store'));
    }
}
