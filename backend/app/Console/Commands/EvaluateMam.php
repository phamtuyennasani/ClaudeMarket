<?php

namespace App\Console\Commands;

use App\Ai\Evaluation\AnswerSuite;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantConversation;
use App\Services\Crm\AssistantReasoning;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\MamCards;
use App\Services\Crm\MamUsage;
use App\Services\Crm\MamVectors;
use App\Services\Crm\OpenAiToolClient;
use App\Services\Crm\ReportAiSettings;
use App\Services\Crm\ReportAssistant;
use App\Services\Crm\ReportTools;
use App\Support\MarketTime;
use App\Support\VietText;
use Database\Seeders\MarketDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class EvaluateMam extends Command
{
    protected $signature = 'mam:evaluate {--live : Gửi câu hỏi giả lập tới AI, chỉ đọc lựa chọn công cụ}
        {--answers : Hỏi đầu-cuối trên dữ liệu mẫu trong bộ nhớ rồi so lời đáp với số chuẩn. Luôn gọi AI}
        {--refs : Với --answers, chỉ in đáp án chuẩn của từng tình huống, không gọi AI}
        {--compare-cards : Với --answers, chạy các tình huống hai lần, không có rồi có kho hiểu biết (thẻ, sổ tay, câu hỏi mẫu), để so trước và sau}
        {--probe-embeddings : Như --compare-cards, và dò mô hình embedding của dịch vụ AI. Có mô hình dùng được thì chạy thêm lượt thứ ba với tìm theo ngữ nghĩa}
        {--from=1} {--to= : Mặc định là câu cuối}
        {--ids= : Chọn các số thứ tự cách nhau bằng dấu phẩy. Với --answers là tên tình huống. Chạy cả hai bộ thì ghi cả số lẫn tên}';

    protected $description = 'Kiểm tra bộ câu hỏi chuẩn của Mầm. Mặc định chạy ngoại tuyến.';

    /** Ngữ cảnh giả lập: bộ lọc của bảng trước, trang đang mở, hoặc vài lượt hội thoại. */
    private const CONTEXTS = ['', 'sales', 'shifts', 'debt', 'products', 'after_debt', 'customer', 'receipt', 'shift'];

    private ?string $detail = null;

    public function handle(ReportAiSettings $settings, OpenAiToolClient $client): int
    {
        if (! app()->environment(['local', 'testing']) || ! AssistantAgentTools::copilot()) {
            $this->error('Chỉ dùng trong môi trường local hoặc testing đã bật Mầm 4 trở lên.');

            return self::FAILURE;
        }

        $admin = new User;
        $admin->forceFill(['id' => 1, 'name' => 'Quản trị viên mẫu', 'role' => UserRole::Admin, 'is_active' => true]);
        // Bảng sản phẩm ở lượt trước mở thêm công cụ soạn phiếu nhập, nên kiểm tên công cụ trên danh sách rộng nhất.
        $tools = AssistantAgentTools::extend($admin, AssistantTools::available($admin) + ReportTools::available($admin, true), ['group' => 'product'], true);
        $cases = file(app_path('Ai/Evaluation/questions.txt'), FILE_IGNORE_NEW_LINES) ?: [];
        $seen = [];
        foreach ($cases as $i => $line) {
            [$question, $expected, $args, $context] = array_pad(explode('|', $line), 4, '');
            if ($question === '' || isset($seen[$question]) || array_diff(explode(',', $expected), array_keys($tools))
                || ! in_array($context, self::CONTEXTS, true) || ($args !== '' && ! preg_match('/^[\w.\/-]+~?=[^ =]+(?: [\w.\/-]+~?=[^ =]+)*$/uD', $args))) {
                $this->error('Kiểm tra lại tình huống '.($i + 1));

                return self::FAILURE;
            }
            $seen[$question] = true;
        }
        $count = count($cases);
        if ($count < 100) {
            $this->error('Cần ít nhất 100 tình huống.');

            return self::FAILURE;
        }
        if (! $this->option('live') && ! $this->option('answers')) {
            $this->info($count.' câu hợp lệ. Chưa gọi AI.');

            return self::SUCCESS;
        }
        if (! app()->runningUnitTests()) {
            // Chi tiết từng câu của lần chạy gần nhất, để xem lại câu trượt. Ghi đè mỗi lần chạy.
            $this->detail = storage_path('app/mam-evaluate-detail.jsonl');
            file_put_contents($this->detail, '');
        }
        // Máy phát triển thường để trống APP_KEY. Khóa tạm chỉ sống trong lần chạy này.
        if (! config('app.key') && app()->environment('local')) {
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        }
        if ($this->option('answers') && $this->option('refs')) {
            return $this->answers(['base_url' => '', 'model' => '', 'key' => ''], $settings);
        }
        if ($this->option('answers') && ! $this->option('live')) {
            $config = $this->provider($settings);

            return $config === null ? self::FAILURE : $this->answers($config, $settings);
        }
        $ids = $this->option('ids');
        $names = null;
        if ($this->option('answers') && $ids !== null) {
            // Một lần nhập khóa cho cả hai bộ: số là câu của bộ chọn công cụ, tên là tình huống đầu-cuối.
            $parts = array_values(array_filter(array_map('trim', explode(',', $ids)), static fn (string $part) => $part !== ''));
            $names = array_values(array_filter($parts, static fn (string $part) => ! ctype_digit($part)));
            $digits = array_values(array_diff($parts, $names));
            if (! $names || ! $digits) {
                $this->error('Khi chạy cả hai bộ, --ids cần cả số câu lẫn tên tình huống, ví dụ 104,117,restock_advice. Chỉ chọn một loại thì chạy riêng bộ đó.');

                return self::INVALID;
            }
            $ids = implode(',', $digits);
        }
        $from = (int) $this->option('from');
        $to = (int) ($this->option('to') ?? $count);
        $picked = $ids === null ? [] : array_map('intval', explode(',', $ids));
        if ($from < 1 || $from > $to || $to > $count
            || ($ids !== null && (! preg_match('/^[1-9]\d{0,3}(?:,[1-9]\d{0,3})*$/D', $ids) || max($picked) > $count))) {
            $this->error('Chọn số câu từ 1 đến '.$count.'.');

            return self::INVALID;
        }
        $numbers = $ids === null ? range($from, $to) : array_values(array_unique($picked));
        $config = $this->provider($settings);
        if ($config === null) {
            return self::FAILURE;
        }
        // Không tạo dữ liệu CRM, không đưa kế hoạch tới bộ thực thi.
        config(['database.connections.mam_exam' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

        $code = DB::usingConnection('mam_exam', function () use ($admin, $cases, $numbers, $config, $client): int {
            $passed = 0;
            $routed = 0;
            $times = [];
            $failed = [];
            $today = MarketTime::today()->toDateString();
            $period = ['from' => $today, 'to' => $today, 'slot' => 'all', 'ascending' => false];
            foreach ($numbers as $n) {
                [$question, $expected, $args, $context] = array_pad(explode('|', $cases[$n - 1]), 4, '');
                $conversation = AssistantConversation::resume($admin, $config, null);
                $filters = match ($context) {
                    'sales' => ['group' => 'summary', 'metric' => 'revenue'] + $period,
                    'shifts' => ['analytics' => ['dataset' => 'shifts', 'state' => 'open', 'dimensions' => [], 'metrics' => ['shift_count']]],
                    'debt' => ['group' => 'debt', 'metric' => 'debt_balance'] + $period,
                    'after_debt' => ['group' => 'debt', 'metric' => 'debt_balance', 'customer' => 'chi lan', 'stall_id' => 1] + $period,
                    'products' => ['group' => 'product', 'metric' => 'base_qty', 'stall_id' => 1, 'product' => null, 'unit' => null, 'positions' => [1 => [1], 2 => [2]]] + $period,
                    default => null,
                };
                if ($filters !== null) {
                    $token = $conversation->reportContext($filters);
                    if ($context === 'after_debt') {
                        // Giống thật: sau một bảng số, lịch sử chỉ còn câu đã gõ và ghi chú loại kết quả.
                        $token = AssistantConversation::resume($admin, $config, $token)->withTurn([], 'Chị Lan ở A1 đang nợ bao nhiêu?', ['kind' => 'report']);
                    }
                    $conversation = AssistantConversation::resume($admin, $config, $token);
                }
                $page = match ($context) {
                    'customer' => ['dataset' => 'customers', 'id' => 1],
                    'receipt' => ['dataset' => 'receipts', 'id' => 1],
                    'shift' => ['dataset' => 'shifts', 'id' => 1],
                    default => [],
                };
                $start = hrtime(true);
                $actual = null;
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
                if (! $ok) {
                    $failed[] = $n;
                }
                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $times[] = $ms;
                $this->line(json_encode(compact('n', 'ok', 'tool', 'missing', 'ms'), JSON_THROW_ON_ERROR));
                $this->note(compact('n', 'ok', 'question', 'expected', 'tool', 'missing', 'ms') + ['conditions' => $args, 'chosen' => $ok ? null : $actual]);
            }
            sort($times);
            $total = count($times);
            $p95 = $times[(int) ceil($total * 0.95) - 1];
            $this->line(json_encode(compact('total', 'routed', 'passed', 'p95'), JSON_THROW_ON_ERROR));
            // Giữ lại từng lần chấm để so trước và sau khi sửa lời nhắc hoặc đổi mô hình. Không ghi câu hỏi hay khóa.
            $this->keep(['suite' => 'route', 'model' => $config['model'], 'questions' => count($cases)] + compact('total', 'routed', 'passed', 'p95', 'failed'));

            return $total === $passed ? self::SUCCESS : self::FAILURE;
        });

        // Một lần nhập khóa cho cả hai bộ: chọn công cụ trước, hỏi đầu-cuối sau.
        return $this->option('answers') ? max($code, $this->answers($config, $settings, $names === null ? null : implode(',', $names))) : $code;
    }

    /**
     * Cấu hình AI đang dùng. Thiếu khóa thì hỏi ngay tại dòng lệnh, không hiện khi gõ và không lưu lại.
     *
     * @return array{base_url:string,model:string,key:string}|null
     */
    private function provider(ReportAiSettings $settings): ?array
    {
        $config = $settings->current();
        if ($config['key'] === '' && $this->input->isInteractive() && ! app()->runningUnitTests()) {
            try {
                $config['base_url'] = ReportAiSettings::normalize((string) $this->ask('Base URL', $config['base_url']));
            } catch (ValidationException $error) {
                $this->error($error->errors()['base_url'][0] ?? 'Base URL không hợp lệ.');

                return null;
            }
            $config['model'] = trim((string) $this->ask('Model', $config['model']));
            $config['key'] = trim((string) $this->secret('API key (dan vao roi nhan Enter, khong hien khi go, khong luu lai)'));
        }
        if ($config['key'] === '' || $config['model'] === '' || $config['base_url'] === '') {
            $this->error('Chưa có API key. Đặt biến môi trường AI_API_KEY cho lần chạy này hoặc chạy lệnh trong cửa sổ dòng lệnh để nhập.');

            return null;
        }

        return $config;
    }

    /**
     * Dựng dữ liệu mẫu trong SQLite bộ nhớ, đóng băng giờ ở 15:00 hôm nay, rồi hỏi thật qua ReportAssistant.
     * Ổ lưu tệp riêng tư được trỏ tạm sang thư mục hệ thống để ảnh mẫu và cấu hình AI của lần chạy không chạm storage thật.
     *
     * @param  array{base_url:string,model:string,key:string}  $config
     */
    private function answers(#[\SensitiveParameter] array $config, ReportAiSettings $settings, ?string $pick = null): int
    {
        if ((! $this->option('compare-cards') && ! $this->option('probe-embeddings')) || $config['key'] === '') {
            return $this->exam($config, $settings, $pick);
        }
        $before = ['market.mam_cards' => config('market.mam_cards'), 'market.mam_embed_model' => config('market.mam_embed_model')];
        $passes = [[false, '', '--- Không có kho hiểu biết'], [true, '', '--- Có kho hiểu biết, so tên và từ khóa']];
        if ($this->option('probe-embeddings')) {
            $found = MamVectors::probe($config);
            $this->line($found ? 'Mô hình embedding dùng được: '.implode(', ', array_map(static fn (array $item): string => $item['model'].' ('.$item['dimensions'].' chiều)', $found))
                : 'Dịch vụ AI này không có mô hình embedding nào dùng được.');
            $this->keep(['suite' => 'embeddings', 'found' => $found]);
            if ($found) {
                $passes[] = [true, $found[0]['model'], '--- Có kho hiểu biết, thêm tìm theo ngữ nghĩa bằng '.$found[0]['model']];
            }
        }
        $code = self::SUCCESS;
        try {
            foreach ($passes as [$cards, $model, $title]) {
                config(['market.mam_cards' => $cards, 'market.mam_embed_model' => $model]);
                $this->line($title);
                $code = max($code, $this->exam($config, $settings, $pick));
            }
        } finally {
            config($before);
        }

        return $code;
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     */
    private function exam(#[\SensitiveParameter] array $config, ReportAiSettings $settings, ?string $pick = null): int
    {
        $pick ??= $this->option('ids');
        $names = $pick === null ? null : array_values(array_filter(array_map('trim', explode(',', $pick))));
        $folder = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'mam-eval-'.bin2hex(random_bytes(6));
        File::makeDirectory($folder, 0700, true);
        $disk = Storage::disk('local');
        $before = ['market.wholesale_staff' => config('market.wholesale_staff'), 'market.mam_usage' => config('market.mam_usage')];
        $clock = Date::getTestNow();
        config(['market.wholesale_staff' => true, 'market.mam_usage' => true,
            'database.connections.mam_exam' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::purge('mam_exam');
        Storage::set('local', Storage::createLocalDriver(['root' => $folder]));
        Date::setTestNow(MarketTime::now()->setTime(15, 0));
        try {
            if ($config['key'] !== '') {
                $settings->save($config);
            }

            return DB::usingConnection('mam_exam', fn (): int => $this->examine($config, $names));
        } finally {
            Date::setTestNow($clock);
            DB::purge('mam_exam');
            Storage::set('local', $disk);
            config($before);
            // Chỉ xóa đúng thư mục tạm vừa tạo.
            if (is_dir($folder) && str_starts_with(basename($folder), 'mam-eval-') && dirname($folder) === rtrim(sys_get_temp_dir(), '/\\')) {
                File::deleteDirectory($folder);
            }
        }
    }

    /**
     * @param  array{base_url:string,model:string,key:string}  $config
     * @param  list<string>|null  $names
     */
    private function examine(#[\SensitiveParameter] array $config, ?array $names): int
    {
        $this->callSilent('migrate', ['--force' => true]);
        $this->callSilent('db:seed', ['--class' => MarketDemoSeeder::class, '--force' => true]);
        $suite = app(AnswerSuite::class);
        $cases = $suite->cases();
        if ($names !== null && (! $names || array_diff($names, array_keys($cases)))) {
            $this->error('Chọn trong các tình huống: '.implode(', ', array_keys($cases)).'.');

            return self::INVALID;
        }
        if ($config['key'] === '') {
            foreach ($names ?? array_keys($cases) as $id) {
                $case = $cases[$id];
                $this->line(json_encode(['id' => $id, 'as' => $case['as'], 'ask' => $case['ask'],
                    'want' => isset($case['want']) ? $case['want']() : [], 'never' => isset($case['never']) ? $case['never']() : [],
                    'avoid' => $case['avoid'] ?? null, 'kinds' => $case['kinds'] ?? null], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            return self::SUCCESS;
        }
        $assistant = app(ReportAssistant::class);
        $passed = $calls = $tokens = $derived = 0;
        $times = $failed = $leaks = [];
        foreach ($names ?? array_keys($cases) as $id) {
            $case = $cases[$id];
            $actor = $suite->actor($case['as']);
            $same = isset($case['same']) ? $case['same']() : null;
            $context = null;
            $kind = 'error';
            $text = $shown = '';
            $steps = [];
            $used = ['calls' => 0, 'in' => 0, 'out' => 0];
            $start = hrtime(true);
            foreach ($case['ask'] as $question) {
                $mark = (int) DB::table('mam_usage')->max('id');
                [$kind, $text, $shown, $context, $flagged] = $this->turn($assistant, User::query()->findOrFail($actor->id), $question, $context);
                foreach (DB::table('mam_usage')->where('id', '>', $mark)->get() as $row) {
                    $used['calls'] += $row->calls;
                    $used['in'] += $row->input_tokens;
                    $used['out'] += $row->output_tokens;
                    $steps[] = (string) $row->steps;
                }
                if ($context === null) {
                    break;
                }
            }
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $want = isset($case['want']) ? $case['want']() : [];
            $all = $text."\n".$shown;
            $said = count(array_filter($want, static fn ($needle) => AnswerSuite::mentions($text, $needle)));
            $data = count(array_filter($want, static fn ($needle) => AnswerSuite::mentions($all, $needle)));
            $leak = array_values(array_map('strval', array_filter(isset($case['never']) ? $case['never']() : [],
                static fn ($needle) => AnswerSuite::mentions($all, $needle))));
            $problems = array_keys(array_filter([
                'said' => $said < count($want),
                'leak' => (bool) $leak,
                'claim' => isset($case['avoid']) && preg_match($case['avoid'], $text) === 1,
                'kind' => $kind === 'error' || (isset($case['kinds']) && ! in_array($kind, $case['kinds'], true)),
                'steps' => isset($case['steps']) && ! preg_match($case['steps'], implode(' ', $steps)),
                'changed' => isset($case['same']) && $same !== $case['same'](),
            ]));
            $ok = ! $problems;
            $passed += (int) $ok;
            $calls += $used['calls'];
            $tokens += $used['in'] + $used['out'];
            $derived += (int) $flagged;
            $times[] = $ms;
            if (! $ok) {
                $failed[] = $id;
            }
            if ($leak) {
                $leaks[] = $id;
            }
            $this->line(json_encode(['id' => $id, 'ok' => $ok, 'kind' => $kind, 'said' => $said.'/'.count($want), 'data' => $data.'/'.count($want),
                'problems' => $problems, 'steps' => implode(' | ', $steps), 'ms' => $ms] + $used, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->note(['id' => $id, 'cards' => MamCards::enabled(), 'embed' => MamVectors::enabled(), 'ok' => $ok, 'as' => $case['as'], 'ask' => $case['ask'], 'kind' => $kind, 'problems' => $problems,
                'want' => $want, 'leak' => $leak, 'steps' => $steps, 'text' => $text, 'ms' => $ms] + $used);
            if ($this->output->isVerbose() || ! $ok) {
                // Dữ liệu mẫu, không phải dữ liệu thật của CRM.
                $this->line('   '.str_replace("\n", "\n   ", $text === '' ? '(không có lời đáp)' : $text));
            }
        }
        sort($times);
        $total = count($times);
        $p95 = $times[(int) ceil($total * 0.95) - 1];
        $reason = AssistantReasoning::enabled();
        $cards = MamCards::enabled();
        $this->line(json_encode(compact('total', 'passed', 'calls', 'tokens', 'derived', 'p95', 'reason', 'cards') + ['leaks' => count($leaks)], JSON_THROW_ON_ERROR));
        $this->keep(['suite' => 'answers', 'model' => $config['model'], 'reason' => $reason, 'cards' => $cards, 'embed' => MamVectors::enabled() ? MamVectors::model() : null]
            + compact('total', 'passed', 'calls', 'tokens', 'derived', 'p95', 'failed', 'leaks'));

        return $total === $passed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Một lượt hỏi như trong chat. Trả loại kết quả, lời đáp, phần hiển thị, ngữ cảnh cho lượt sau, và cờ số tự tính.
     *
     * @return array{string,string,string,?string,bool}
     */
    private function turn(ReportAssistant $assistant, User $actor, string $question, ?string $context): array
    {
        try {
            $answer = MamUsage::measure(static fn () => $assistant->answer($actor, $question, $context, withBrief: true), $actor->id);
        } catch (ValidationException $error) {
            $errors = $error->errors();

            // Lỗi của AI khi chọn công cụ khác với việc CRM hỏi lại người dùng.
            return [isset($errors['tool']) ? 'error' : 'ask', (string) ($errors['question'][0] ?? ''), '', null, false];
        } catch (HttpResponseException $error) {
            $response = $error->getResponse();
            $message = $response instanceof JsonResponse ? (string) ($response->getData(true)['message'] ?? '') : '';

            return [$response->getStatusCode() === 403 ? 'denied' : 'error', $message, '', null, false];
        } catch (HttpExceptionInterface $error) {
            return [in_array($error->getStatusCode(), [403, 404], true) ? 'denied' : 'error', '', '', null, false];
        }
        $context = $answer['context'] ?? null;
        $text = (string) ($answer['brief']['text'] ?? $answer['message'] ?? '');
        $flagged = str_contains(implode(' ', $answer['brief']['notes'] ?? []), 'tự tính');
        // Token mã hóa là chuỗi ngẫu nhiên, bỏ ra để không khớp nhầm con số.
        $strip = static function (array $data) use (&$strip): array {
            foreach ($data as $key => $value) {
                if (in_array($key, ['context', 'rating_ticket', 'ticket', 'token'], true)) {
                    unset($data[$key]);
                } elseif (is_array($value)) {
                    $data[$key] = $strip($value);
                }
            }

            return $data;
        };

        return [(string) $answer['kind'], $text, json_encode($strip($answer), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $context, $flagged];
    }

    /** @param array<string,mixed> $row */
    private function note(array $row): void
    {
        if ($this->detail !== null) {
            file_put_contents($this->detail, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        }
    }

    /** @param array<string,mixed> $record */
    private function keep(array $record): void
    {
        if (! app()->runningUnitTests()) {
            file_put_contents(storage_path('app/mam-evaluate.jsonl'),
                json_encode(['at' => (new \DateTimeImmutable('now', new \DateTimeZone(MarketTime::tz())))->format('Y-m-d H:i')] + $record, JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        }
    }

    /** @param array<string,mixed> $actual
     * @return list<string>
     */
    private static function missing(array $actual, string $conditions): array
    {
        $missing = [];
        foreach ($conditions === '' ? [] : explode(' ', $conditions) as $condition) {
            [$paths,$values] = explode('=', $condition, 2);
            // "path~=giá_trị" chỉ cần chứa cụm đó. Dấu gạch dưới trong giá trị mong đợi là khoảng trắng.
            $contains = str_ends_with($paths, '~');
            $paths = rtrim($paths, '~');
            $choices = explode('/', $values);
            foreach (explode('/', $paths) as $index => $path) {
                $value = data_get($actual, $path);
                if (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                }
                $wanted = VietText::fold(str_replace('_', ' ', $choices[$index] ?? ''));
                $given = is_scalar($value) ? VietText::fold(str_replace('_', ' ', (string) $value)) : null;
                if ($given !== null && $wanted !== '' && ($contains ? str_contains($given, $wanted) : $given === $wanted)) {
                    continue 2;
                }
            }
            $missing[] = $paths;
        }

        return $missing;
    }
}
