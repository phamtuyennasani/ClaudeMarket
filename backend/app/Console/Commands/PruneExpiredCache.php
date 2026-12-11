<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Laravel không tự xóa mục cache hết hạn, dù lưu trong cơ sở dữ liệu hay thành tệp: chỉ xóa khi
 * đúng khóa đó được đọc lại. Bộ đếm giới hạn tần suất tạo khóa theo từng địa chỉ mạng và từng số
 * điện thoại thử đăng nhập, nên ai gọi dồn dập với địa chỉ hay số luôn đổi thì cache phình mãi.
 *
 * Cache lưu thành tệp (CACHE_STORE=file) tốn inode của hosting nhiều nhất: mỗi khóa là một tệp nằm
 * trong hai tầng thư mục riêng (storage/framework/cache/data/ab/cd/...), tức tới ba inode một khóa.
 * Lệnh này xóa tệp hết hạn rồi gỡ luôn thư mục rỗng.
 */
class PruneExpiredCache extends Command
{
    /** Thư mục rỗng phải để yên chừng này giây mới gỡ, tránh gỡ đúng lúc một lệnh sắp ghi vào. */
    private const EMPTY_DIRECTORY_GRACE = 600;

    protected $signature = 'market:prune-cache';

    protected $description = 'Xóa các mục cache đã hết hạn (dòng trong cơ sở dữ liệu hoặc tệp trong storage)';

    public function handle(): int
    {
        $store = (string) config('cache.default');

        return match (config("cache.stores.$store.driver")) {
            'database' => $this->pruneDatabase($store),
            'file' => $this->pruneFiles($store),
            default => $this->nothingToDo(),
        };
    }

    private function nothingToDo(): int
    {
        $this->info('Cache không lưu trong cơ sở dữ liệu hay thành tệp, không có gì để dọn.');

        return self::SUCCESS;
    }

    private function pruneDatabase(string $store): int
    {
        // Các mục để trống trong config/cache.php thì dùng kết nối và tên bảng mặc định của Laravel.
        $connection = config("cache.stores.$store.connection");
        $lockConnection = config("cache.stores.$store.lock_connection") ?: $connection;
        $table = (string) (config("cache.stores.$store.table") ?: 'cache');
        $lockTable = (string) (config("cache.stores.$store.lock_table") ?: 'cache_locks');
        $now = now()->getTimestamp();

        $rows = DB::connection($connection)->table($table)->where('expiration', '<=', $now)->delete();
        $locks = DB::connection($lockConnection)->table($lockTable)->where('expiration', '<=', $now)->delete();

        $this->info(sprintf('Đã xóa %d dòng cache và %d khóa hết hạn.', $rows, $locks));

        return self::SUCCESS;
    }

    private function pruneFiles(string $store): int
    {
        $paths = array_unique(array_filter([
            config("cache.stores.$store.path"),
            config("cache.stores.$store.lock_path"),
        ]));
        $now = now()->getTimestamp();
        $files = 0;
        $directories = 0;

        foreach ($paths as $path) {
            if (! is_dir($path)) {
                continue;
            }

            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            /** @var SplFileInfo $item */
            foreach ($items as $item) {
                if ($item->isDir()) {
                    $directories += (int) $this->removeIfLongEmpty($item->getPathname(), $now);
                } elseif (! str_starts_with($item->getFilename(), '.') && $this->hasExpired($item->getPathname(), $now)) {
                    // Tệp vừa bị lệnh khác xóa hay đang mở thì bỏ qua, lần chạy sau dọn tiếp.
                    $files += (int) @unlink($item->getPathname());
                }
            }
        }

        $this->info(sprintf('Đã xóa %d tệp cache hết hạn và %d thư mục rỗng.', $files, $directories));

        return self::SUCCESS;
    }

    /**
     * Tệp cache của Laravel mở đầu bằng 10 chữ số là giây hết hạn (9999999999 là giữ mãi).
     * Tệp không đúng dạng này thì không phải của cache: để yên.
     */
    private function hasExpired(string $path, int $now): bool
    {
        $expire = @file_get_contents($path, false, null, 0, 10);

        return is_string($expire) && strlen($expire) === 10 && ctype_digit($expire) && (int) $expire <= $now;
    }

    /**
     * Chỉ gỡ thư mục đã rỗng từ trước: thư mục vừa rỗng trong lần chạy này có giờ sửa mới, để lần sau.
     */
    private function removeIfLongEmpty(string $path, int $now): bool
    {
        if ((new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS))->valid()) {
            return false;
        }

        $changedAt = (int) @filemtime($path);

        return $changedAt > 0 && $changedAt <= $now - self::EMPTY_DIRECTORY_GRACE && @rmdir($path);
    }
}
