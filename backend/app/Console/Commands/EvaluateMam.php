<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantConversation;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\OpenAiToolClient;
use App\Services\Crm\ReportAiSettings;
use App\Services\Crm\ReportTools;
use App\Support\MarketTime;
use App\Support\VietText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EvaluateMam extends Command
{
    protected $signature = 'mam:evaluate {--live : Gửi câu hỏi giả lập tới AI, chỉ đọc lựa chọn công cụ}
        {--from=1} {--to=100} {--ids= : Chọn các số thứ tự cách nhau bằng dấu phẩy}';

    protected $description = 'Kiểm tra bộ 100 câu hỏi chuẩn của Mầm. Mặc định chạy ngoại tuyến.';

    public function handle(ReportAiSettings $settings, OpenAiToolClient $client): int
    {
        if (! app()->environment(['local', 'testing']) || ! AssistantAgentTools::copilot()) {
            $this->error('Chỉ dùng trong môi trường local hoặc testing đã bật Mầm 4 trở lên.');

            return self::FAILURE;
        }

        $admin = new User;
        $admin->forceFill(['id' => 1, 'name' => 'Quản trị viên mẫu', 'role' => UserRole::Admin, 'is_active' => true]);
        $tools = AssistantAgentTools::extend($admin, AssistantTools::available($admin) + ReportTools::available($admin, true), [], true);
        $cases = file(app_path('Ai/Evaluation/questions.txt'), FILE_IGNORE_NEW_LINES) ?: [];
        $seen = [];
        foreach ($cases as $i => $line) {
            [$question, $expected, $args, $context] = array_pad(explode('|', $line), 4, '');
            if ($question === '' || isset($seen[$question]) || array_diff(explode(',', $expected), array_keys($tools))
                || ! in_array($context, ['', 'sales', 'shifts', 'customer'], true) || ($args !== '' && ! preg_match('/^[\w.\/-]+=[^ =]+(?: [\w.\/-]+=[^ =]+)*$/uD', $args))) {
                $this->error('Kiểm tra lại tình huống '.($i + 1));

                return self::FAILURE;
            }
            $seen[$question] = true;
        }
        if (count($cases) !== 100) {
            $this->error('Cần đủ 100 tình huống.');

            return self::FAILURE;
        }
        if (! $this->option('live')) {
            $this->info('100 câu hợp lệ. Chưa gọi AI.');

            return self::SUCCESS;
        }

        $ids = $this->option('ids');
        $from = (int) $this->option('from');
        $to = (int) $this->option('to');
        if ($from < 1 || $from > $to || $to > count($cases)
            || ($ids !== null && ! preg_match('/^(?:100|[1-9]\d?)(?:,(?:100|[1-9]\d?))*$/D', $ids))) {
            $this->error('Chọn số câu từ 1 đến 100.');

            return self::INVALID;
        }
        $numbers = $ids === null ? range($from, $to) : array_unique(array_map('intval', explode(',', $ids)));
        $config = $settings->current();
        // Không tạo dữ liệu CRM, không đưa kế hoạch tới bộ thực thi.
        config(['database.connections.mam_exam' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

        return DB::usingConnection('mam_exam', function () use ($admin, $cases, $numbers, $config, $client): int {
            $passed = 0;
            $routed = 0;
            $times = [];
            foreach ($numbers as $n) {
                [$question, $expected, $args, $context] = array_pad(explode('|', $cases[$n - 1]), 4, '');
                $conversation = AssistantConversation::resume($admin, $config, null);
                if ($context === 'sales' || $context === 'shifts') {
                    $today = MarketTime::today()->toDateString();
                    $filters = $context === 'sales'
                        ? ['group' => 'summary', 'metric' => 'revenue', 'from' => $today, 'to' => $today, 'slot' => 'all', 'ascending' => false]
                        : ['analytics' => ['dataset' => 'shifts', 'state' => 'open', 'dimensions' => [], 'metrics' => ['shift_count']]];
                    $conversation = AssistantConversation::resume($admin, $config, $conversation->reportContext($filters));
                }
                $page = $context === 'customer' ? ['dataset' => 'customers', 'id' => 1] : [];
                $start = hrtime(true);
                try {
                    [$tool,$actual] = $client->respond($admin, $config, $question, $conversation, progress: static fn () => null, page: $page);
                    $matched = in_array($tool, explode(',', $expected), true);
                    $routed += (int) $matched;
                    $missing = self::missing($actual, $args);
                    $ok = $matched && ! $missing;
                } catch (Throwable $exception) {
                    $tool = null;
                    $missing = [class_basename($exception)];
                    $ok = false;
                }
                $passed += (int) $ok;
                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $times[] = $ms;
                $this->line(json_encode(compact('n', 'ok', 'tool', 'missing', 'ms'), JSON_THROW_ON_ERROR));
            }
            sort($times);
            $total = count($times);
            $p95 = $times[(int) ceil($total * 0.95) - 1];
            $this->line(json_encode(compact('total', 'routed', 'passed', 'p95'), JSON_THROW_ON_ERROR));

            return $total === $passed ? self::SUCCESS : self::FAILURE;
        });
    }

    /** @param array<string,mixed> $actual
     * @return list<string>
     */
    private static function missing(array $actual, string $conditions): array
    {
        $missing = [];
        foreach ($conditions === '' ? [] : explode(' ', $conditions) as $condition) {
            [$paths,$values] = explode('=', $condition, 2);
            $choices = explode('/', $values);
            foreach (explode('/', $paths) as $index => $path) {
                $value = data_get($actual, $path);
                if (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                }
                if (is_scalar($value) && VietText::fold((string) $value) === VietText::fold($choices[$index] ?? '')) {
                    continue 2;
                }
            }
            $missing[] = $paths;
        }

        return $missing;
    }
}
