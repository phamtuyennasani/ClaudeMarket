<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use SplFileInfo;

/**
 * Dọn phiên của trang CRM theo lịch, để thư mục storage/framework/sessions (mỗi phiên một tệp,
 * tức một inode của hosting) hay bảng sessions không phình.
 *
 * Laravel chỉ dọn phiên hết hạn theo kiểu rút thăm (2 trên 100 lệnh), nên lúc vắng người dùng
 * phiên cũ nằm lại rất lâu. Lệnh này dọn chắc chắn mỗi lần chạy, và bỏ sớm phiên của khách chưa
 * đăng nhập: máy quét và bot gọi không kèm cookie, mỗi lệnh mở một phiên mới chỉ dùng đúng một
 * lần. Phiên đã đăng nhập vẫn sống đủ `session.lifetime` phút.
 */
class PruneSessions extends Command
{
    /** Khóa Laravel ghi vào phiên khi đã đăng nhập CRM (`login_web_<mã>`). */
    private const LOGIN_KEY = 'login_web_';

    protected $signature = 'market:prune-sessions';

    protected $description = 'Xóa phiên hết hạn và phiên của khách chưa đăng nhập để lâu';

    public function handle(): int
    {
        $now = now()->getTimestamp();
        $lifetime = max(1, (int) config('session.lifetime')) * 60;
        $guest = (int) config('market.guest_session_minutes') * 60;
        // Để 0 thì phiên của khách sống như phiên thường.
        $guest = $guest > 0 ? min($guest, $lifetime) : $lifetime;

        $removed = match (config('session.driver')) {
            'file' => $this->pruneFiles((string) config('session.files'), $now - $lifetime, $now - $guest),
            'database' => $this->pruneRows($now - $lifetime, $now - $guest),
            default => null,
        };

        if ($removed === null) {
            $this->info('Phiên không lưu thành tệp hay trong cơ sở dữ liệu, không có gì để dọn.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Đã xóa %d phiên.', $removed));

        return self::SUCCESS;
    }

    /** Mỗi phiên một tệp, giờ sửa tệp là lần dùng cuối. */
    private function pruneFiles(string $path, int $expiredBefore, int $guestBefore): int
    {
        if (! is_dir($path)) {
            return 0;
        }

        $removed = 0;

        /** @var SplFileInfo $file */
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $file) {
            // Chừa .gitignore và thư mục con (nếu có).
            if (! $file->isFile() || str_starts_with($file->getFilename(), '.')) {
                continue;
            }

            $usedAt = (int) @filemtime($file->getPathname());

            if ($usedAt === 0 || $usedAt > $guestBefore) {
                continue;
            }

            if ($usedAt <= $expiredBefore || $this->isGuestFile($file->getPathname())) {
                // Tệp vừa bị lệnh khác xóa hay đang mở thì bỏ qua, lần chạy sau dọn tiếp.
                $removed += (int) @unlink($file->getPathname());
            }
        }

        return $removed;
    }

    /** Phiên mã hóa (SESSION_ENCRYPT=true) thì không đọc được nội dung: coi như đã đăng nhập. */
    private function isGuestFile(string $path): bool
    {
        if (config('session.encrypt')) {
            return false;
        }

        $content = @file_get_contents($path);

        return $content !== false && ! str_contains($content, self::LOGIN_KEY);
    }

    private function pruneRows(int $expiredBefore, int $guestBefore): int
    {
        $table = fn () => DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));

        return $table()->where('last_activity', '<=', $expiredBefore)->delete()
            + $table()->whereNull('user_id')->where('last_activity', '<=', $guestBefore)->delete();
    }
}
