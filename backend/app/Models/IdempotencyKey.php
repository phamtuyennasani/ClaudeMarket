<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    use MassPrunable;

    /**
     * Giữ kết quả bao lâu để app gửi lại vẫn nhận đúng kết quả cũ. App gửi bù ngay khi có mạng
     * lại, nên 60 ngày là dư; xóa bớt để bảng không phình mãi (mỗi dòng giữ cả câu trả lời).
     */
    public const KEEP_DAYS = 60;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['response_status' => 'integer'];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
