<?php

namespace App\Ai\Agents;

use App\Ai\Middleware\MamPlan;
use App\Ai\Tools\CrmTool;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Laravel\Ai\ToolChoice;

/**
 * Một lượt của Mầm. SDK cần bước thứ hai để chạy tool ở bước đầu.
 * MamPlan dừng bước thứ hai trước khi gửi. CRM quyết định có cần lượt đọc mới.
 */
#[MaxSteps(2)]
#[ToolChoice(ToolChoice::required)]
final class Mam implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools
{
    use Promptable;

    /** @param  list<array{role:string,content:string}>  $history */
    public function __construct(
        private readonly string $instructions,
        private readonly MamPlan $plan,
        private readonly array $history = [],
    ) {}

    public function instructions(): string
    {
        return $this->instructions;
    }

    /** @return array{stream:bool} */
    public function providerOptions(Lab|string $provider): array
    {
        // Mặc định giữ cách gọi JSON cũ. SDK đặt lại true khi chạy stream().
        return ['stream' => false];
    }

    /** @return list<Message> */
    public function messages(): array
    {
        // Chỉ nhận lịch sử giới hạn đã giải mã từ AssistantConversation, không lưu ảnh hay bảng vào SDK.
        return array_map(Message::tryFrom(...), $this->history);
    }

    /** @return list<CrmTool> */
    public function tools(): array
    {
        return array_map(fn ($spec) => new CrmTool($spec['function'], $this->plan), array_values($this->plan->definitions));
    }

    /** @return list<MamPlan> */
    public function middleware(): array
    {
        return [$this->plan];
    }
}
