<?php

namespace App\Ai;

use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\ReportAiSettings;
use App\Services\Crm\ReportTools;
use Generator;
use GuzzleHttp\Handler\CurlHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Laravel\Ai\Gateway\OpenAiCompatible\OpenAiCompatibleGateway;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\Data\ToolCall;

/** Giao thức, ảnh và tool calling do SDK xử lý. CRM ràng buộc đích kết nối và kiểm tra dữ liệu thô. */
final class MamGateway extends OpenAiCompatibleGateway
{
    private bool $receivedJson = false;

    public function __construct(Dispatcher $events, private readonly bool $image)
    {
        parent::__construct($events);
    }

    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        $options = ReportAiSettings::transport($this->baseUrl($provider));

        // Cố định cURL cho cả stream để giữ CURLOPT_RESOLVE khi Guzzle có thể chọn PHP streams.
        return parent::client($provider, $timeout)
            ->setHandler(new CurlHandler)
            ->connectTimeout(5)->withOptions($options)
            ->afterResponse(function (Response $response): Response {
                if (! $response->successful()) {
                    throw MamUnavailable::fromStatus($response->status(), $this->image);
                }
                $this->receivedJson = str_contains(strtolower($response->header('Content-Type')), 'json');

                return $response;
            });
    }

    /** @param  array<string,mixed>  $data */
    protected function parseTextResponse(array $data, Provider $provider, bool $structured): StepResponse
    {
        $choice = $data['choices'][0] ?? null;
        $message = $choice['message'] ?? null;
        if (! is_array($message) || ($message['role'] ?? 'assistant') !== 'assistant' || isset($message['function_call'])
            || ! in_array($choice['finish_reason'] ?? 'tool_calls', ['tool_calls', 'stop'], true)) {
            throw new MamUnavailable;
        }
        $calls = $message['tool_calls'] ?? [];
        if (! is_array($calls) || ! array_is_list($calls)) {
            throw new MamUnavailable;
        }
        foreach ($calls as $call) {
            if (! is_array($call) || ($call['type'] ?? null) !== 'function') {
                ReportTools::invalid();
            }
            self::checkArguments($call['function']['name'] ?? null, $call['function']['arguments'] ?? null);
        }
        // Một số cổng chỉ gửi tool_calls. Bỏ văn bản tự do lẫn trong đề xuất.
        $data['choices'][0]['finish_reason'] ??= 'tool_calls';
        $data['choices'][0]['message'] = ['role' => 'assistant', 'tool_calls' => $calls];

        return parent::parseTextResponse($data, $provider, $structured);
    }

    /** @return Generator<int,mixed,mixed,StepResponse|null> */
    protected function processTextStream(string $invocationId, Provider $provider, string $model, mixed $streamBody): Generator
    {
        if ($this->receivedJson) {
            // Cổng bỏ qua stream và trả một JSON đầy đủ. Dùng chính phản hồi đó, tránh tính phí hai lần.
            $data = json_decode($streamBody->getContents(), true, 32, JSON_THROW_ON_ERROR);
            $this->validateTextResponse($data);

            return $this->parseTextResponse($data, $provider, false);
        }

        return yield from parent::processTextStream($invocationId, $provider, $model, $streamBody);
    }

    /** @return Generator<int,array<string,mixed>> */
    protected function parseServerSentEvents(mixed $streamBody): Generator
    {
        $bytes = 0;
        foreach (parent::parseServerSentEvents($streamBody) as $data) {
            if (! is_array($data)) {
                throw new MamUnavailable;
            }
            $delta = $data['choices'][0]['delta'] ?? [];
            if (! is_array($delta) || ($delta['role'] ?? 'assistant') !== 'assistant' || isset($delta['function_call'])) {
                throw new MamUnavailable;
            }
            $calls = $delta['tool_calls'] ?? [];
            if (! is_array($calls) || ! array_is_list($calls)) {
                ReportTools::invalid();
            }
            foreach ($calls as $part) {
                if (! is_array($part) || ($part['type'] ?? 'function') !== 'function'
                    || ! is_int($part['index'] ?? 0) || ($part['index'] ?? 0) < 0 || ($part['index'] ?? 0) >= AssistantAgentTools::MAX_READS
                    || ! is_string($part['function']['arguments'] ?? '')) {
                    ReportTools::invalid();
                }
                $bytes += strlen($part['function']['arguments'] ?? '');
                if ($bytes > 196608) {
                    ReportTools::invalid();
                }
            }

            // Không chuyển lời văn tự do hay suy luận của nhà cung cấp sang sự kiện SDK.
            unset($data['choices'][0]['delta']['reasoning_content'], $data['choices'][0]['delta']['reasoning'], $data['choices'][0]['delta']['content']);
            yield $data;
        }
    }

    /**
     * @param  array<int,array<string,mixed>>  $toolCalls
     * @return array<ToolCall>
     */
    protected function mapStreamToolCalls(array $toolCalls): array
    {
        foreach ($toolCalls as $call) {
            self::checkArguments($call['name'] ?? null, $call['arguments'] ?? null);
        }

        return parent::mapStreamToolCalls($toolCalls);
    }

    private static function checkArguments(mixed $name, mixed $json): void
    {
        // SDK mặc định đổi JSON hỏng thành []. Không cho phép lệnh thiếu dữ liệu biến thành lệnh hợp lệ.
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
        if (! is_array($args) || ($args !== [] && array_is_list($args))) {
            ReportTools::invalid('Tham số phải là một đối tượng JSON.');
        }
    }
}
