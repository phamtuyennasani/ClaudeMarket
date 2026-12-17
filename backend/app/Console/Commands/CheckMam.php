<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\BusinessMemory;
use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantConversation;
use App\Services\Crm\AssistantHistory;
use App\Services\Crm\AssistantKnowledge;
use App\Services\Crm\AssistantReadSession;
use App\Services\Crm\AssistantReasoning;
use App\Services\Crm\AssistantSchedule;
use App\Services\Crm\MamCards;
use App\Services\Crm\MamDigestInsight;
use App\Services\Crm\MamExamples;
use App\Services\Crm\MamVectors;
use App\Services\Crm\OpenAiToolClient;
use App\Services\Crm\ReportAiSettings;
use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Providers\OpenAiCompatibleProvider;
use Throwable;

/** Kiểm tra sau khi khôi phục VPS. Mặc định không gọi nhà cung cấp hoặc ghi dữ liệu CRM. */
final class CheckMam extends Command
{
    protected $signature = 'mam:check
        {--test-ai : Gửi một câu hỏi mẫu để kiểm tra model chọn công cụ phân tích, có thể phát sinh phí}';

    protected $description = 'Kiểm tra cấu hình Mầm, quyền đọc dữ liệu và cấu hình AI sau khi chuyển máy chủ';

    public function handle(ReportAiSettings $settings, OpenAiToolClient $client): int
    {
        if (! config('market.report_assistant') || ! config('market.mam_v2')) {
            $this->error('Mầm hoặc phân tích dữ liệu đang tắt. Kiểm tra MARKET_REPORT_ASSISTANT, MARKET_MAM_V2 và dựng lại config:cache.');

            return self::FAILURE;
        }
        if (! InstalledVersions::isInstalled('laravel/ai') || ! class_exists(OpenAiCompatibleProvider::class)) {
            $this->error('Thiếu Laravel AI SDK. Chạy composer install từ composer.lock của CRM.');

            return self::FAILURE;
        }
        $this->info((AssistantAgentTools::copilot() ? 'Mầm 5.0' : 'Mầm 3.0').' · Laravel AI SDK '.InstalledVersions::getPrettyVersion('laravel/ai').' · OpenAI Compatible · '
            .(config('market.mam_stream') ? 'stream' : 'JSON'));
        $this->line(AssistantAgentTools::enabled() && config('market.mam_brief')
            ? 'Nhận xét AI đang bật. AI nhận các chỉ số chọn lọc đã ẩn tên khi trả lời báo cáo trong chat.'
            : 'Nhận xét AI đang tắt. CRM hiển thị các bảng như cũ.');
        $this->line(AssistantReasoning::enabled()
            ? 'Đọc kết quả thật đang bật. AI nhận tên và số liệu trong quyền người hỏi, tra tiếp tối đa '.AssistantReasoning::READ_ROUNDS.' vòng rồi tự viết câu trả lời. Tắt bằng MARKET_MAM_REASON=false.'
            : 'Đọc kết quả thật đang tắt. AI không nhận tên và số liệu trong bảng.');
        if (MamDigestInsight::enabled()) {
            $this->line('Bản tin định kỳ có thêm lời nhận định AI viết từ các dòng CRM đã tính, một lượt gọi AI cho mỗi bản tin được gửi. Tắt bằng MARKET_MAM_DIGEST_AI=false.');
        }
        if (! config('app.key')) {
            $this->error('Cần khôi phục APP_KEY gốc của CRM.');

            return self::FAILURE;
        }

        try {
            $owner = AssistantReadSession::readOnly(function () {
                foreach (['stalls', 'shifts', 'sales', 'sale_lines', 'sale_returns', 'sale_return_lines', 'lots', 'products',
                    'product_packagings', 'customers', 'receipts', 'settings', 'assistant_receipt_memories'] as $table) {
                    DB::table($table)->limit(1)->exists();
                }

                return User::query()->where('role', UserRole::Admin)->where('is_active', true)->first(['id', 'role', 'is_active']);
            });
        } catch (Throwable) {
            $this->error('Không đọc được cơ sở dữ liệu. Kiểm tra quyền SELECT, kết nối và php artisan migrate:status.');

            return self::FAILURE;
        }
        if (! $owner) {
            $this->error('Chưa tìm thấy tài khoản chủ CRM đang hoạt động trên cơ sở dữ liệu này.');

            return self::FAILURE;
        }
        if (AssistantAgentTools::enabled()) {
            try {
                AssistantReadSession::readOnly(function () {
                    $sample = BusinessMemory::query()->latest('id')->first();
                    if ($sample && ! isset($sample->payload['description'])) {
                        throw new \UnexpectedValueException;
                    }
                });
                $this->info('Đã bật phân tích nhiều bước. Đọc được bảng trí nhớ nghiệp vụ.');
            } catch (Throwable) {
                $this->error('Kiểm tra migration assistant_business_memories, quyền SELECT và APP_KEY gốc để giải mã trí nhớ.');

                return self::FAILURE;
            }
        }
        if (! Schema::hasTable('mam_decisions') || ! Schema::hasColumn('mam_usage','trace')) {
            $this->error('Kiểm tra migration add_mam_controls.');
            return self::FAILURE;
        }
        if (AssistantHistory::enabled()) {
            if (! Schema::hasTable('mam_conversations')) {
                $this->error('Chưa có bảng lịch sử. Kiểm tra migration mam_conversations.');

                return self::FAILURE;
            }
            $this->info('Lịch sử cá nhân đã sẵn sàng.');
        }
        if (AssistantKnowledge::enabled()) {
            try {
                AssistantReadSession::readOnly(static fn () => DB::table('mam_documents')->limit(1)->exists());
            } catch (Throwable) {
                $this->error('Không đọc được thư viện. Kiểm tra migration và quyền SELECT trên mam_documents.');

                return self::FAILURE;
            }
            $this->info('Đọc được bảng tài liệu của Mầm.');
        }
        if (MamCards::enabled()) {
            try {
                [$cards, $aliases, $day] = AssistantReadSession::readOnly(static fn () => [
                    DB::table('mam_cards')->count(), DB::table('mam_aliases')->count(), DB::table('mam_cards')->max('as_of'),
                ]);
            } catch (Throwable) {
                $this->error('Không đọc được thẻ hiểu biết. Kiểm tra migration create_mam_cards và quyền SELECT trên mam_cards, mam_aliases.');

                return self::FAILURE;
            }
            $this->line($cards > 0
                ? 'Thẻ hiểu biết: '.$cards.' thẻ, tính đến '.substr((string) $day, 0, 10).', '.$aliases.' cách gọi đã học. Vài thẻ khớp câu hỏi được kèm cho AI. Tắt bằng MARKET_MAM_CARDS=false.'
                : 'Thẻ hiểu biết đang bật nhưng chưa có thẻ nào. Chạy php artisan mam:cards, sau đó lịch tự tính lại mỗi đêm.');
            $this->line('Sổ tay của vựa '.(config('market.mam_handbook') ? 'được kèm cho AI khi liên quan câu hỏi' : 'không gửi cho AI').'. Câu hỏi mẫu '
                .(MamExamples::enabled() ? 'đang bật: '.DB::table('mam_examples')->count().' câu đã được đánh giá hữu ích.' : 'đang tắt.'));
            $this->line(MamVectors::enabled()
                ? 'Tìm theo ngữ nghĩa đang bật ('.MamVectors::model().'): '.DB::table('mam_vectors')->where('model', MamVectors::model())->count().' vector.'
                : 'Tìm theo ngữ nghĩa đang tắt (chưa đặt MAM_EMBED_MODEL). Mầm so tên và từ khóa.');
        }
        try {
            AssistantReadSession::readOnly(static function () {
                if (AssistantSchedule::enabled()) {
                    DB::table('mam_schedules')->limit(1)->exists();
                }
                if (AssistantAgentTools::copilot() && config('market.mam_usage')) {
                    DB::table('mam_usage')->limit(1)->exists();
                }
            });
        } catch (Throwable) {
            $this->error('Kiểm tra migration và quyền SELECT trên mam_schedules, mam_usage.');

            return self::FAILURE;
        }
        if (AssistantSchedule::enabled()) {
            if (cache()->has(AssistantSchedule::HEARTBEAT)) {
                $this->info('Mầm đã chạy lịch thành công trong 5 phút qua.');
            } else {
                $this->warn('Chưa ghi nhận lần chạy lịch thành công trong 5 phút qua. Kiểm tra cron schedule:run mỗi phút.');
            }
        }
        $this->info('Đọc được các bảng chính và trí nhớ của Mầm trong giao dịch chỉ đọc.');
        $this->line(config('market.mam_db_username') ? 'Đang dùng tài khoản đọc riêng.' : 'Đang dùng tài khoản CRM cho kết nối đọc.');
        try {
            $config = $settings->current();
            if ($config['key'] === '' || $config['model'] === '') {
                $this->error(Storage::disk('local')->exists('crm/assistant.enc')
                    ? 'Thiếu cấu hình đã lưu. Kiểm tra APP_KEY cũ, quyền đọc assistant.enc hoặc kết nối lại trong Cài đặt.'
                    : 'Khôi phục assistant.enc hoặc nhập Base URL, API key và model trong Cài đặt.');

                return self::FAILURE;
            }
            ReportAiSettings::normalize($config['base_url']);
            $this->info('Đọc được cấu hình AI. Chỉ --test-ai mới gửi câu hỏi mẫu.');
        } catch (Throwable) {
            $this->error('Kiểm tra APP_KEY, quyền đọc storage và Base URL của dịch vụ AI.');

            return self::FAILURE;
        }
        if ($this->option('test-ai')) {
            try {
                [$tool, $args] = $client->respond($owner, $config,
                    'So sánh doanh thu từng vựa tuần này với cả tuần trước, tính cả phần trăm thay đổi.',
                    AssistantConversation::resume($owner, $config, null));
                if ($tool !== 'crm_analyze' || ($args['group'] ?? null) !== 'stall' || ($args['metrics'][0] ?? null) !== 'revenue'
                    || ($args['period'] ?? null) !== 'this_week' || ($args['compare'] ?? null) !== 'last_week') {
                    $this->error('Model phản hồi nhưng chưa chọn đúng công cụ so sánh hai tuần.');

                    return self::FAILURE;
                }
            } catch (Throwable) {
                $this->error('Chưa kiểm tra được model. Dùng Thử kết nối trong Cài đặt để kiểm tra nhà cung cấp.');

                return self::FAILURE;
            }
            $this->info('Model đã chọn đúng công cụ và hai kỳ. Không gửi kết quả báo cáo.');
        }

        return self::SUCCESS;
    }
}
