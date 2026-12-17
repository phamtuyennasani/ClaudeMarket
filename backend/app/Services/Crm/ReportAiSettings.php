<?php

namespace App\Services\Crm;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Khóa chỉ giải mã trong máy chủ. File riêng, ghi nguyên tử, không giới hạn độ dài bởi bảng settings. */
final class ReportAiSettings
{
    private function path(): string
    {
        return Storage::disk('local')->path('crm/assistant.enc');
    }

    /** @return array{base_url:string, model:string, key:string} */
    public function current(): array
    {
        if (is_file($this->path())) {
            try {
                $saved = json_decode(Crypt::decryptString(File::get($this->path())), true, 4, JSON_THROW_ON_ERROR);
                if (is_string($saved['base_url'] ?? null) && is_string($saved['model'] ?? null) && is_string($saved['key'] ?? null)) {
                    return $saved;
                }
            } catch (DecryptException|\JsonException) {
                // APP_KEY đã đổi. Không tự gửi dữ liệu tới một nhà cung cấp khác.
            }

            return ['base_url' => '', 'model' => '', 'key' => ''];
        }

        return [
            'base_url' => rtrim((string) config('services.report_ai.base_url'), '/'),
            'model' => (string) config('services.report_ai.model'),
            'key' => trim((string) config('services.report_ai.key')),
        ];
    }

    /** @return array{base_url:string,model:string,configured:bool} */
    public function status(): array
    {
        $active = $this->current();

        return ['base_url' => $active['base_url'], 'model' => $active['model'], 'configured' => $active['key'] !== ''];
    }

    /** @param array{base_url:string,model:string,key:string} $settings */
    public function save(#[\SensitiveParameter] array $settings): void
    {
        $path = $this->path();
        File::ensureDirectoryExists(dirname($path), 0700);
        File::replace($path, Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)), 0600);
    }

    public function disconnect(): void
    {
        $active = $this->current();
        $active['key'] = '';
        $this->save($active);
    }

    /** Không tự chuyển khóa đã lưu sang địa chỉ mới.
     * @return array{base_url:string,model:string,key:string}
     */
    public function candidate(string $url, string $model, #[\SensitiveParameter] ?string $key): array
    {
        $url = self::normalize($url);
        $active = $this->current();
        $key = trim((string) $key);
        if ($key === '' && $url === $active['base_url']) {
            $key = $active['key'];
        }
        if ($key === '' || preg_match('/[^\x21-\x7E]/', $key)) {
            throw ValidationException::withMessages(['api_key' => 'Nhập API key cho địa chỉ này. Khi đổi Base URL cần nhập lại khóa.']);
        }

        return ['base_url' => $url, 'model' => trim($model), 'key' => $key];
    }

    public static function normalize(string $input): string
    {
        $input = rtrim(trim($input), '/');
        $parts = parse_url($input);
        if (! is_array($parts) || ! isset($parts['scheme'],$parts['host']) || ! filter_var($input, FILTER_VALIDATE_URL)
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) || str_contains($input, '\\')) {
            self::badUrl();
        }
        $host = strtolower($parts['host']);
        $scheme = strtolower($parts['scheme']);
        $local = self::isLocal($host);
        if (($scheme !== 'https' && ! ($local && $scheme === 'http')) || ($parts['port'] ?? 443) < 1
            || (! $local && (! str_contains($host, '.') || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)))) {
            self::badUrl();
        }
        $path = $parts['path'] ?? '';
        if (! preg_match('~^[/A-Za-z0-9._-]*$~D', $path) || str_contains($path, '..')) {
            self::badUrl();
        }
        if (str_ends_with($path, '/chat/completions')) {
            $path = substr($path, 0, -strlen('/chat/completions'));
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').($path ?: '/v1');
    }

    private static function isLocal(string $host): bool
    {
        return app()->environment('local') && in_array($host, ['localhost', '127.0.0.1'], true);
    }

    /** Kiểm tra rồi cố định IP của kết nối để DNS không thể đổi đích sau khi kiểm tra.
     * @return array<string, mixed>
     */
    public static function transport(string $baseUrl): array
    {
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $port = parse_url($baseUrl, PHP_URL_PORT) ?? (str_starts_with($baseUrl, 'https:') ? 443 : 80);
        if (! extension_loaded('curl')) {
            self::badUrl();
        }
        if (self::isLocal($host)) {
            $ip = '127.0.0.1';
        } else {
            if (preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/iD', $host)
                && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                self::badUrl();
            }
            $ip = gethostbyname($host);
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                self::badUrl();
            }
        }

        return ['allow_redirects' => false, 'proxy' => '', 'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip]]];
    }

    private static function badUrl(): never
    {
        throw ValidationException::withMessages(['base_url' => 'Dùng Base URL HTTPS công khai, không thêm khóa, tham số hoặc đường dẫn riêng tư.']);
    }
}
