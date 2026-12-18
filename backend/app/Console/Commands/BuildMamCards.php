<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Crm\AssistantKnowledge;
use App\Services\Crm\MamCards;
use App\Services\Crm\MamExamples;
use App\Services\Crm\MamVectors;
use App\Services\Crm\ReportAiSettings;
use Illuminate\Console\Command;
use Throwable;

final class BuildMamCards extends Command
{
    protected $signature = 'mam:cards
        {--ask= : Xem các thẻ sẽ kèm theo một câu hỏi của chủ CRM, không tính lại thẻ}
        {--aliases : Xem các cách gọi Mầm đã học}
        {--forget= : Quên một cách gọi theo số ở cột đầu của --aliases}
        {--probe : Dò xem dịch vụ AI đang kết nối có mô hình embedding nào dùng được, bằng một câu thử vô hại}';

    protected $description = 'Tính lại thẻ hiểu biết của Mầm về mặt hàng, khách và nhà cung cấp từ lịch sử CRM. Lịch chạy mỗi đêm.';

    public function handle(): int
    {
        if ($this->option('probe')) {
            $found = MamVectors::probe(app(ReportAiSettings::class)->current());
            foreach ($found as $item) {
                $this->line($item['model'].' · '.$item['dimensions'].' chiều');
            }
            $found ? $this->info('Đặt MAM_EMBED_MODEL bằng một tên ở trên rồi chạy php artisan mam:cards để tạo vector.')
                : $this->warn('Dịch vụ AI đang kết nối không có mô hình embedding nào dùng được. Mầm tiếp tục so tên và từ khóa.');

            return self::SUCCESS;
        }
        if ($this->option('forget') !== null) {
            $done = MamCards::forget((int) $this->option('forget'));
            $done ? $this->info('Đã quên cách gọi này.') : $this->error('Không có cách gọi mang số này.');

            return $done ? self::SUCCESS : self::INVALID;
        }
        if ($this->option('aliases')) {
            $rows = MamCards::aliases();
            if (! $rows) {
                $this->info('Mầm chưa học cách gọi nào.');
            }
            foreach ($rows as $row) {
                $this->line($row['id'].' · '.$row['kind'].' · “'.$row['alias'].'” → '.$row['target'].' · '.$row['hits'].' lần · '.$row['last']);
            }

            return self::SUCCESS;
        }
        if (! config('market.report_assistant')) {
            $this->warn('Chatbot Mầm đang tắt (MARKET_CHATBOT=false) nên không tính lại thẻ.');

            return self::SUCCESS;
        }
        if (! config('market.mam_cards')) {
            $this->warn('Thẻ hiểu biết đang tắt (MARKET_MAM_CARDS=false).');

            return self::SUCCESS;
        }
        if (is_string($this->option('ask'))) {
            $owner = User::query()->where('role', UserRole::Admin)->where('is_active', true)->orderBy('id')->first();
            $cards = $owner ? MamCards::recall($owner, $this->option('ask')) : [];
            if (! $cards) {
                $this->info(MamCards::enabled() ? 'Không có thẻ nào khớp câu hỏi này.' : 'Chưa bật đọc số thật (MARKET_MAM_REASON) nên thẻ không được kèm vào câu hỏi.');
            }
            foreach ($cards as $card) {
                $this->line('['.$card['kind'].'] '.$card['title'].($card['aliases'] ? ' · còn gọi: '.implode('; ', $card['aliases']) : ''));
                foreach ($card['facts'] as $fact) {
                    $this->line('   '.$fact);
                }
            }

            return self::SUCCESS;
        }
        $counts = MamCards::rebuild();
        $this->info('Đã tính lại thẻ: '.$counts['product'].' mặt hàng, '.$counts['customer'].' khách, '.$counts['supplier'].' nhà cung cấp. Cách gọi đã học: '.$counts['aliases'].'.');
        if (MamVectors::enabled()) {
            try {
                $made = MamVectors::sync('card', MamCards::texts()) + MamVectors::sync('note', AssistantKnowledge::corpus()) + MamVectors::sync('example', MamExamples::texts());
                $this->info('Tìm theo ngữ nghĩa ('.MamVectors::model().'): tạo mới '.$made.' vector.');
            } catch (Throwable $error) {
                // Thẻ vẫn dùng được bằng cách so tên và từ khóa. Không in nội dung lỗi vì có thể chứa địa chỉ dịch vụ.
                $this->warn('Chưa tạo được vector ngữ nghĩa ('.class_basename($error).'). Kiểm tra MAM_EMBED_MODEL bằng php artisan mam:cards --probe.');
            }
        }

        return self::SUCCESS;
    }
}
