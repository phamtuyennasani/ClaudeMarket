<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Sao lưu cả cơ sở dữ liệu ra một tệp .sql bằng mysqldump. Lỗi ở bước nào cũng ném ngoại lệ,
 * để lệnh gọi nó dừng lại thay vì đi tiếp với bản sao hỏng.
 */
class DatabaseBackup
{
    /** @return string Đường dẫn tệp đã sao lưu. */
    public function run(string $directory): string
    {
        $config = DB::connection()->getConfig();
        if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Chỉ sao lưu được MySQL hoặc MariaDB.');
        }

        $finder = new ExecutableFinder;
        $binary = $finder->find('mysqldump') ?? $finder->find('mariadb-dump');
        if ($binary === null) {
            throw new RuntimeException('Máy chủ chưa có lệnh mysqldump.');
        }

        File::ensureDirectoryExists($directory, 0700);
        $target = $directory.'/co-so-du-lieu.sql';

        // Mật khẩu để trong tệp tạm chỉ mình đọc được, không để trên dòng lệnh (ai xem tiến trình cũng thấy).
        $credentials = (string) tempnam(sys_get_temp_dir(), 'sao-luu-');
        chmod($credentials, 0600);

        try {
            File::put($credentials, $this->credentials($config));
            $process = new Process([
                $binary, '--defaults-extra-file='.$credentials, '--single-transaction', '--quick',
                '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file='.$target, (string) $config['database'],
            ]);
            $process->setTimeout(900)->run();
        } finally {
            File::delete($credentials);
        }

        if (! $process->isSuccessful() || ! $this->finished($target)) {
            throw new RuntimeException('mysqldump lỗi: '.(trim($process->getErrorOutput()) ?: 'tệp sao lưu chưa trọn vẹn'));
        }
        chmod($target, 0600);

        return $target;
    }

    /** @param  array<string, mixed>  $config */
    private function credentials(array $config): string
    {
        $lines = ['[client]'];
        $values = ($config['unix_socket'] ?? '') !== ''
            ? ['socket' => $config['unix_socket']]
            : ['host' => $config['host'] ?? '127.0.0.1', 'port' => $config['port'] ?? 3306];
        $values += ['user' => $config['username'] ?? '', 'password' => $config['password'] ?? ''];
        foreach ($values as $key => $value) {
            $lines[] = $key.'="'.addcslashes((string) $value, '\\"').'"';
        }

        return implode("\n", $lines)."\n";
    }

    /** mysqldump ghi dòng "Dump completed" ở cuối khi đã xuất hết. */
    private function finished(string $path): bool
    {
        $handle = is_file($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            return false;
        }
        fseek($handle, -min(200, (int) filesize($path)), SEEK_END);
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        return str_contains($tail, 'Dump completed');
    }
}
