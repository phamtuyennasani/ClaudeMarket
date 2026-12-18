<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Bản APK mới nhất của app vựa đang nằm trên máy chủ, để CRM có nút tải và báo khi có bản mới.
 *
 * GitHub Actions (`.github/workflows/build-apk.yml`) dựng APK rồi chép vào `public_html/downloads` hai tệp:
 * `app-sap.apk` và `app-sap.json` (phiên bản, số bản dựng, giờ dựng). Thư mục chỉ giữ bản mới nhất. Tệp APK do
 * nginx trả thẳng ở `/downloads/app-sap.apk`, không đi qua PHP.
 */
final class AppRelease
{
    public const FILE = 'app-sap.apk';

    public const INFO = 'app-sap.json';

    /**
     * Bản đang có trên máy chủ; null khi chưa có tệp APK nào.
     *
     * `key` đổi mỗi khi có bản khác: là số bản dựng, hoặc giờ sửa của tệp khi thiếu tệp thông tin (APK chép tay).
     *
     * @return array{version: string|null, build: int|null, commit: string|null, built_at: string|null, size: int, url: string, key: string}|null
     */
    public static function current(): ?array
    {
        $dir = self::dir();
        $apk = $dir.DIRECTORY_SEPARATOR.self::FILE;

        if (! is_file($apk)) {
            return null;
        }

        $info = self::info($dir.DIRECTORY_SEPARATOR.self::INFO);
        $modified = (int) filemtime($apk);
        $build = is_numeric($info['build'] ?? null) && (int) $info['build'] > 0 ? (int) $info['build'] : null;
        $key = $build === null ? 't'.$modified : (string) $build;

        return [
            'version' => self::text($info['version'] ?? null, 30),
            'build' => $build,
            'commit' => self::text($info['commit'] ?? null, 40),
            'built_at' => MarketTime::iso(self::time($info['built_at'] ?? null) ?? CarbonImmutable::createFromTimestampUTC($modified)),
            'size' => (int) filesize($apk),
            // Thêm khóa của bản vào đường dẫn để trình duyệt và máy chủ đệm không trả lại tệp cũ.
            'url' => '/downloads/'.self::FILE.'?v='.$key,
            'key' => $key,
        ];
    }

    /** Thư mục chứa APK; đổi được bằng cấu hình để test không đụng thư mục công khai thật. */
    public static function dir(): string
    {
        $dir = config('market.app_release.dir');

        return is_string($dir) && $dir !== '' ? $dir : public_path('downloads');
    }

    /** @return array<string, mixed> */
    private static function info(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = mb_substr(trim((string) $value), 0, $max);

        return $text === '' ? null : $text;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
