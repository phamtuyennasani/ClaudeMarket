<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Support\MarketTime;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Mỗi lượt nhận một tin nhắn hoặc một lời gọi hàm. Kết quả nghiệp vụ luôn ở CRM. */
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
     * @return array{string, array<string, mixed>}
     */
    public function respond(User $user, #[\SensitiveParameter] array $config, string $question, AssistantConversation $conversation, #[\SensitiveParameter] ?string $image = null, bool $receipt = false): array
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

        $admin = AssistantTools::available($user);
        if ($receipt || $image !== null) {
            AssistantTools::authorize($user, 'receipt_create');

            return $this->call($config, $question, [], ['receipt_create' => $admin['receipt_create']], [], $image);
        }
        $tools = $admin + ReportTools::available($user, ($previous['group'] ?? null) === 'product');

        return $this->call($config, $question, $context, $tools, $conversation->messages);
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
    ): array {
        if ($config['key'] === '' || $config['model'] === '') {
            self::fail('Chủ CRM cần kết nối dịch vụ AI trong Cài đặt trước khi tra cứu.', 503);
        }
        $baseUrl = ReportAiSettings::normalize($config['base_url']);
        $options = ReportAiSettings::transport($baseUrl);
        $system = AssistantVoice::prompt($tools, $context, $history !== []);
        $content = $image === null ? $question : [
            ['type' => 'text', 'text' => $question],
            ['type' => 'image_url', 'image_url' => ['url' => $image]],
        ];
        try {
            $response = Http::acceptJson()->asJson()->withToken($config['key'])->withOptions($options)
                ->connectTimeout(5)->timeout($image === null ? 42 : 85)->post($baseUrl.'/chat/completions', [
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
        if (! is_array($calls) || count($calls) !== 1 || ($calls[0]['type'] ?? '') !== 'function'
            || ! in_array($choice['finish_reason'] ?? 'tool_calls', ['tool_calls', 'stop'], true)) {
            self::fail('AI chưa trả lời đầy đủ hoặc yêu cầu nhiều công cụ cùng lúc. Bạn thử hỏi lại từng việc nhé.');
        }
        $name = $calls[0]['function']['name'] ?? null;
        $json = $calls[0]['function']['arguments'] ?? null;
        if (! is_string($name)) {
            ReportTools::invalid('Thiếu tên công cụ.');
        }
        if (! is_string($json) || strlen($json) > ($name === 'receipt_create' ? 196608 : 24576)) {
            ReportTools::invalid(is_array($json) ? 'Tham số được trả về dưới dạng đối tượng.' : 'Thiếu tham số hoặc vượt giới hạn kích thước.');
        }
        try {
            $args = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            ReportTools::invalid('Chuỗi tham số không phải JSON hợp lệ.');
        }
        if (! is_array($args)) {
            ReportTools::invalid('Tham số phải là một đối tượng JSON.');
        }
        if (isset($tools[$name]) && ! isset(ReportTools::GROUPS[$name])) {
            AssistantTools::check($tools[$name]['function']['parameters'], $args);
        } else {
            ReportTools::validate($tools, $name, $args);
        }

        return [$name, $args];
    }

    private static function fail(string $message, int $status = 502): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], $status)->header('Cache-Control', 'private, no-store'));
    }
}
