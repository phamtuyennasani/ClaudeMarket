<?php

namespace App\Ai\Middleware;

use App\Ai\MamUnavailable;
use App\Ai\Tools\CrmTool;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\MamUsage;
use App\Services\Crm\ReportTools;
use Closure;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;

/** Tách riêng từng lượt, kiểm tra toàn bộ đề xuất trước khi cho CRM đọc hoặc mở bản soạn. */
final class MamPlan
{
    /** @var list<array{string,array<string,mixed>}> */
    private array $proposals = [];

    private int $expected = 0;

    /** @param  array<string,array<string,mixed>>  $definitions */
    public function __construct(public readonly array $definitions) {}

    /** @param  Closure(PendingStep):StepResult  $next */
    public function handle(PendingStep $step, Closure $next): StepResult
    {
        // Không cho vòng lặp mặc định gửi lại tham số, kết quả, hoặc tự sửa và gọi lại.
        if (! $step->isFirstStep()) {
            return StepResult::stop();
        }
        foreach ($step->tools as $tool) {
            if (! $tool instanceof CrmTool || ! isset($this->definitions[$tool->name()])) {
                ReportTools::invalid();
            }
        }

        return $next($step)->then(function (StepResponse $response) {
            MamUsage::current()?->observe($response->usage);
            $this->expected = count($response->toolCalls);
            $limit = isset($this->definitions['crm_read_plan']) ? AssistantAgentTools::MAX_READS : 1;
            if ($response->finishReason !== FinishReason::ToolCalls || $this->expected < 1 || $this->expected > $limit) {
                throw new MamUnavailable('Mình chưa nhận được kế hoạch hợp lệ. Bạn thử chia yêu cầu thành các nhóm nhỏ hơn nhé.');
            }
            foreach ($response->toolCalls as $call) {
                $this->check($call->name, $call->arguments);
            }
        });
    }

    /** @param  array<string,mixed>  $args */
    public function propose(string $name, array $args): void
    {
        $this->proposals[] = [$name, $args];
    }

    /** @return array{string,array<string,mixed>} */
    public function result(): array
    {
        if ($this->expected === 0 || count($this->proposals) !== $this->expected) {
            throw new MamUnavailable;
        }

        $steps = [];
        foreach ($this->proposals as [$name, $args]) {
            if ($name !== 'crm_read_plan') {
                $steps[] = [$name, $args];

                continue;
            }
            if ($this->expected !== 1) {
                ReportTools::invalid();
            }
            foreach ($args['steps'] as $step) {
                $tool = $step['tool'];
                unset($step['tool']);
                $this->check($tool, $step);
                $steps[] = [$tool, $step];
            }
        }
        if (count($steps) === 1) {
            return $steps[0];
        }
        $seen = [];
        foreach ($steps as [$tool, $params]) {
            if (! isset($this->definitions['crm_read_plan']) || ! AssistantAgentTools::readable($tool)) {
                throw new MamUnavailable('Mình chỉ ghép các lượt tra cứu. Bạn tách thao tác cần duyệt thành một tin riêng nhé.');
            }
            ksort($params);
            $key = $tool.json_encode($params, JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) {
                throw new MamUnavailable('Mình nhận được truy vấn trùng lặp. Bạn thử nhắn lại nhé.');
            }
            $seen[$key] = true;
        }

        return ['crm_read_plan', ['steps' => $steps]];
    }

    /** @param  array<string,mixed>  $args */
    private function check(string $name, array $args): void
    {
        if (isset($this->definitions[$name]) && ! isset(ReportTools::GROUPS[$name])) {
            AssistantTools::check($this->definitions[$name]['function']['parameters'], $args, $name);
        } else {
            ReportTools::validate($this->definitions, $name, $args);
        }
    }
}
