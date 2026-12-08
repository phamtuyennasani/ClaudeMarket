<?php

namespace App\Console\Commands;

use App\Models\ReceiptLineMedia;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneReceiptMedia extends Command
{
    protected $signature = 'market:prune-receipt-media';

    protected $description = 'Xóa ảnh và video phiếu nhập quá thời gian lưu trữ';

    public function handle(): int
    {
        $cutoff = MarketTime::now()->subMonthsNoOverflow(MarketSettings::int('media_retention_months'))->utc();
        $failed = false;
        foreach (ReceiptLineMedia::query()->where('created_at', '<', $cutoff)->lazyById(200) as $media) {
            $disk = Storage::disk($media->disk);
            // Tệp đã mất vẫn dọn được bản ghi; xóa tệp lỗi thì giữ bản ghi để thử lại.
            if ($disk->exists($media->path) && ! $disk->delete($media->path)) {
                $this->error('Không xóa được tệp của ảnh hoặc video số '.$media->id.'.');
                $failed = true;

                continue;
            }
            $media->delete();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
