<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Crm\MamCards;
use Illuminate\Console\Command;

final class BuildMamCards extends Command
{
    protected $signature = 'mam:cards
        {--ask= : Xem các thẻ sẽ kèm theo một câu hỏi của chủ CRM, không tính lại thẻ}
        {--aliases : Xem các cách gọi Mầm đã học}
        {--forget= : Quên một cách gọi theo số ở cột đầu của --aliases}';

    protected $description = 'Tính lại thẻ hiểu biết của Mầm về mặt hàng, khách và nhà cung cấp từ lịch sử CRM. Lịch chạy mỗi đêm.';

    public function handle(): int
    {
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

        return self::SUCCESS;
    }
}
