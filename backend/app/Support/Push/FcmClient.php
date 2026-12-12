<?php

namespace App\Support\Push;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gửi thông báo đẩy qua Firebase Cloud Messaging (API HTTP v1), không dùng thư viện ngoài.
 *
 * Cấu hình là tệp khóa service account tải ở Firebase (Project settings, Service accounts),
 * đường dẫn đặt ở FCM_CREDENTIALS. Chưa có tệp thì {@see configured()} trả false và không gửi gì:
 * thông báo vẫn vào hộp thư, chỉ không đẩy ra máy.
 *
 * Mã truy cập OAuth lấy bằng JWT ký RS256 bằng khóa riêng trong tệp, giữ trong cache tới gần lúc hết hạn.
 *
 * Mỗi máy được nhắm bằng Firebase Installation ID (FID) mà app nhận từ FirebaseMessaging.onRegistered
 * (trình duyệt của CRM: onRegistered của Firebase JS SDK), gửi ở trường `message.fid` (trường `token`
 * kiểu cũ Google đã thôi khuyên dùng). Một tin dùng chung cho mọi nền tảng: khối `android` và `webpush`
 * chỉ có tác dụng trên nền tảng tương ứng.
 */
final class FcmClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Kênh thông báo Android, app tạo kênh cùng mã khi khởi động. */
    public const ANDROID_CHANNEL = 'market_notices';

    /**
     * Thông báo tới trình duyệt được Firebase giữ tối đa chừng này giây khi máy đang tắt hoặc trình duyệt chưa chạy.
     * Quá hạn thì bỏ: thông báo cũ vẫn nằm ở chuông của CRM, không dội cả loạt lên màn hình sau kỳ nghỉ dài.
     */
    public const WEB_TTL = 259200;

    /** Nội dung dài hơn thì cắt bớt: màn khóa chỉ cần vài dòng, bản đầy đủ nằm trong hộp thư của app. */
    private const BODY_LIMIT = 400;

    /** @var array{project_id: string, client_email: string, private_key: string, token_uri: string}|false|null */
    private array|false|null $account = null;

    public function __construct(private readonly ?string $credentialsPath) {}

    public function configured(): bool
    {
        return $this->account() !== null;
    }

    public function projectId(): ?string
    {
        return $this->account()['project_id'] ?? null;
    }

    /**
     * Gửi một thông báo tới nhiều máy cùng lúc.
     *
     * @param  list<string>  $fids  Firebase Installation ID của từng máy.
     * @param  array<string, string>  $data  Dữ liệu kèm theo để app mở đúng màn. Mọi giá trị phải là chuỗi.
     * @return array<int, PushOutcome> Kết quả theo đúng thứ tự của $fids.
     */
    public function send(array $fids, string $title, string $body, array $data = []): array
    {
        $account = $this->account();

        if ($account === null || $fids === []) {
            return array_fill(0, count($fids), PushOutcome::Failed);
        }

        try {
            $accessToken = $this->accessToken($account);
        } catch (RuntimeException|ConnectionException $e) {
            Log::warning('FCM: không lấy được mã truy cập.', ['error' => $e->getMessage()]);

            return array_fill(0, count($fids), PushOutcome::Failed);
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$account['project_id']}/messages:send";
        $body = mb_strlen($body) > self::BODY_LIMIT ? mb_substr($body, 0, self::BODY_LIMIT - 1).'…' : $body;

        /** @var array<string, Response|\Throwable> $responses */
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $fid, int $i) => $pool->as("t{$i}")
                ->withToken($accessToken)
                ->timeout(10)
                ->post($url, ['message' => $this->message($fid, $title, $body, $data)]),
            $fids,
            array_keys($fids),
        ));

        $outcomes = [];

        foreach (array_keys($fids) as $i) {
            $outcomes[$i] = $this->outcome($responses["t{$i}"] ?? null);
        }

        return $outcomes;
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function message(string $fid, string $title, string $body, array $data): array
    {
        return array_filter([
            'fid' => $fid,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => $data === [] ? null : $data,
            'android' => [
                // Cao: hiện ngay cả khi máy đang tiết kiệm pin, như tin nhắn.
                'priority' => 'high',
                'notification' => [
                    'channel_id' => self::ANDROID_CHANNEL,
                    'icon' => 'ic_notification',
                    'color' => '#0D8558',
                ],
            ],
            // Trình duyệt của người dùng CRM. Tiêu đề, nội dung và data.url do service worker của CRM
            // (public_html/sw.js) tự hiện và mở; ở đây chỉ đặt mức gấp và hạn giữ của Web Push.
            'webpush' => [
                'headers' => ['Urgency' => 'high', 'TTL' => (string) self::WEB_TTL],
            ],
        ], fn ($value) => $value !== null);
    }

    private function outcome(Response|\Throwable|null $response): PushOutcome
    {
        if (! $response instanceof Response) {
            return PushOutcome::Failed;
        }

        if ($response->successful()) {
            return PushOutcome::Sent;
        }

        $status = (string) $response->json('error.status', '');
        $message = (string) $response->json('error.message', '');
        $codes = $this->errorCodes($response->json('error.details'));

        // Máy đã gỡ app, mã máy hết hiệu lực, hoặc mã của dự án Firebase khác: bỏ máy này.
        // INVALID_ARGUMENT chỉ tính khi lỗi nói về mã máy; lỗi ở phần nội dung thì giữ máy.
        $gone = $response->status() === 404
            || in_array('UNREGISTERED', $codes, true)
            || in_array('SENDER_ID_MISMATCH', $codes, true)
            || ($status === 'INVALID_ARGUMENT' && preg_match('/\b(fid|installation|registration token)\b/i', $message) === 1);

        if ($gone) {
            return PushOutcome::InvalidToken;
        }

        if ($response->status() === 401) {
            // Mã truy cập bị thu hồi trước hạn: lần gửi sau lấy mã mới.
            Cache::forget($this->cacheKey());
        }

        Log::warning('FCM: gửi không được.', ['status' => $response->status(), 'error' => $status ?: $message]);

        return PushOutcome::Failed;
    }

    /**
     * Mã lỗi riêng của FCM (UNREGISTERED, SENDER_ID_MISMATCH...) nằm trong error.details.
     *
     * @return list<string>
     */
    private function errorCodes(mixed $details): array
    {
        if (! is_array($details)) {
            return [];
        }

        $codes = [];

        foreach ($details as $detail) {
            if (is_array($detail) && is_string($detail['errorCode'] ?? null)) {
                $codes[] = $detail['errorCode'];
            }
        }

        return $codes;
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $account
     */
    private function accessToken(array $account): string
    {
        $cached = Cache::get($this->cacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->timeout(10)->post($account['token_uri'], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->assertion($account),
        ]);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('Google từ chối khóa service account (HTTP '.$response->status().').');
        }

        $lifetime = (int) $response->json('expires_in', 3600);
        Cache::put($this->cacheKey(), $token, max(60, $lifetime - 300));

        return $token;
    }

    /**
     * JWT ký RS256 để đổi lấy mã truy cập (luồng service account của Google OAuth 2.0).
     *
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $account
     */
    private function assertion(array $account): string
    {
        $now = time();
        $segments = [
            self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64Url((string) json_encode([
                'iss' => $account['client_email'],
                'scope' => self::SCOPE,
                'aud' => $account['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];

        $key = openssl_pkey_get_private($account['private_key']);

        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Khóa riêng trong tệp service account không đọc được.');
        }

        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    private function cacheKey(): string
    {
        return 'fcm:access-token:'.md5((string) ($this->account()['client_email'] ?? ''));
    }

    /**
     * Đọc tệp khóa một lần. Thiếu tệp hoặc tệp thiếu trường thì coi như chưa cấu hình.
     *
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function account(): ?array
    {
        if ($this->account === null) {
            $this->account = $this->load() ?? false;
        }

        return $this->account === false ? null : $this->account;
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function load(): ?array
    {
        $path = trim((string) $this->credentialsPath);

        if ($path === '') {
            return null;
        }

        if (! str_starts_with($path, '/')) {
            $path = base_path($path);
        }

        if (! is_file($path) || ! is_readable($path)) {
            Log::warning('FCM: không đọc được tệp FCM_CREDENTIALS.', ['path' => $path]);

            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json)) {
            Log::warning('FCM: tệp FCM_CREDENTIALS không phải JSON.');

            return null;
        }

        foreach (['project_id', 'client_email', 'private_key'] as $field) {
            if (! is_string($json[$field] ?? null) || $json[$field] === '') {
                Log::warning('FCM: tệp FCM_CREDENTIALS thiếu trường.', ['field' => $field]);

                return null;
            }
        }

        return [
            'project_id' => $json['project_id'],
            'client_email' => $json['client_email'],
            'private_key' => $json['private_key'],
            'token_uri' => is_string($json['token_uri'] ?? null) ? $json['token_uri'] : 'https://oauth2.googleapis.com/token',
        ];
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
