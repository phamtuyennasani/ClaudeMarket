<?php

namespace App\Services\Crm;

use App\Support\MarketTime;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\TextUsage;
use Throwable;

/** Chỉ đo lượt hỏi. Không ghi thông tin tài khoản, câu hỏi, đối số, tên model hoặc kết quả. */
final class MamUsage
{
    private string $trace;

    /** @var list<string> */
    private array $steps = [];

    private int $calls = 0;

    private int $metered = 0;

    private int $input = 0;

    private int $output = 0;

    private ?string $tool = null;

    /** Cách tra của lượt đầu, giữ tạm tới khi người dùng đánh giá. Không ghi vào bảng thống kê.
     *
     * @var array{question:string,steps:list<array{string,array<string,mixed>}>}|null
     */
    private ?array $example = null;

    private ?int $alias = null;

    public static function current(): ?self
    {
        return request()->attributes->get(self::class);
    }

    public function start(): void
    {
        $this->calls++;
    }

    public function observe(TextUsage $usage): void
    {
        if ($usage->totalTokens() > 0) {
            $this->input += max($usage->inputTokens, 0);
            $this->output += max($usage->outputTokens, 0);
            $this->metered++;
        }
    }

    public function selected(string $tool): void
    {
        $this->steps[] = $tool;
        if ($tool !== 'load_skills') {
            $this->tool ??= $tool;
        }
    }

    /** @param list<array{string,array<string,mixed>}> $steps */
    public function remember(string $question, array $steps): void
    {
        if (mb_strlen($question) <= MamExamples::QUESTION) {
            $this->example = ['question' => $question, 'steps' => array_values($steps)];
        }
    }

    /** Cách gọi Mầm vừa học trong lượt này, để đánh giá xấu có thể bỏ nó. */
    public function learned(?int $alias): void
    {
        $this->alias = $alias ?? $this->alias;
    }

    /** @param Closure():array<string,mixed> $action
     * @return array<string,mixed>
     */
    public static function measure(Closure $action, int $actor): array
    {
        if (! AssistantAgentTools::copilot()) {
            return $action();
        }
        $measure = new self;
        $measure->trace = (string) Str::uuid();
        $start = hrtime(true);
        request()->attributes->set(self::class, $measure);
        $ok = false;
        try {
            $result = $action();
            $ok = true;

            if (config('market.mam_usage') && in_array($result['kind'] ?? null, ['chat', 'report', 'lookup', 'batch', 'analysis', 'draft', 'operation', 'schedule', 'memory'], true)) {
                $result['rating_ticket'] = MamControl::ratingTicket($measure->trace, $actor);
                MamExamples::offer($measure->trace, $actor, in_array($result['kind'], ['report', 'lookup', 'batch', 'analysis'], true) ? $measure->example : null, $measure->alias);
            }

            return $result;
        } finally {
            request()->attributes->remove(self::class);
            try {
                if (config('market.mam_usage')) {
                    $measure->record($start, $ok);
                }
            } catch (Throwable $e) {
                logger()->warning('mam.usage.unavailable', ['type' => $e::class]);
            }
        }
    }

    private function record(int $start, bool $ok): void
    {
        $in = config('market.mam_input_rate');
        $out = config('market.mam_output_rate');
        $estimate = ($this->calls > 0 && $this->calls === $this->metered && is_numeric($in) && is_numeric($out) && $in >= 0 && $out >= 0)
            ? round(($this->input * $in + $this->output * $out) / 1000000, 4) : null;
        DB::table('mam_usage')->insert([
            'trace' => $this->trace, 'steps' => mb_substr(implode(' → ', $this->steps), 0, 550),
            'day' => MarketTime::today()->toDateString(), 'tool' => $this->tool ?? 'unresolved', 'failed' => ! $ok,
            'elapsed_ms' => (int) ((hrtime(true) - $start) / 1e6), 'calls' => $this->calls, 'metered' => $this->metered,
            'input_tokens' => $this->input, 'output_tokens' => $this->output, 'estimate' => $estimate,
        ]);
    }

    /** @return array<string,mixed>|null */
    public static function stats(): ?array
    {
        if (! config('market.mam_usage')) {
            return null;
        }
        $base = DB::table('mam_usage')->where('day', '>=', MarketTime::today()->subDays(29)->toDateString());
        $result = (clone $base)->selectRaw('COUNT(*) AS questions, SUM(calls) AS calls_count, SUM(CASE WHEN failed THEN 1 ELSE 0 END) AS errors_count, SUM(metered) AS metered, AVG(elapsed_ms) AS duration, SUM(input_tokens) AS prompt_tokens, SUM(output_tokens) AS completion_tokens, COUNT(estimate) AS priced, SUM(estimate) AS total_cost')->first();

        return ['questions' => (int) $result->questions, 'calls' => (int) $result->calls_count, 'errors' => (int) $result->errors_count,
            'seconds' => round((float) $result->duration / 1000, 1), 'metered' => (int) $result->metered,
            'tokens' => (int) $result->prompt_tokens + (int) $result->completion_tokens,
            'estimate' => $result->priced && $result->questions == $result->priced ? round((float) $result->total_cost) : null,
            'tools' => $base->selectRaw('tool, COUNT(*) AS amount')->groupBy('tool')->orderByDesc('amount')->limit(6)->get()->all()];
    }
}
