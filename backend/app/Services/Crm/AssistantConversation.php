<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Ngữ cảnh do CRM ký và mã hóa. Lịch sử tùy chọn được quản lý riêng bởi AssistantHistory. */
final readonly class AssistantConversation
{
    private const TURNS = 3;

    public const MAX_TOKEN_LENGTH = 32768;

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<array{role:string,content:string}>  $messages
     */
    private function __construct(
        private int $userId,
        private string $provider,
        public array $filters,
        public array $messages,
    ) {}

    /**
     * Chỉ khôi phục từ bản ghi phía máy chủ đã đối chiếu quyền và nhà cung cấp.
     *
     * @param  array<string,mixed>  $filters
     * @param  list<array{role:string,content:string}>  $messages
     */
    public function continued(array $filters, array $messages): string
    {
        return $this->encode($filters, array_slice($messages, -2 * self::TURNS));
    }

    /** @param array{base_url:string,model:string,key:string} $config */
    public static function resume(User $user, #[\SensitiveParameter] array $config, ?string $token): self
    {
        $provider = hash('sha256', json_encode($config, JSON_THROW_ON_ERROR));
        if (! $token) {
            return new self($user->id, $provider, [], []);
        }
        try {
            $state = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
            if (is_array($state) && ($state['user'] ?? null) === $user->id && ($state['expires'] ?? 0) > now()->timestamp
                && ($state['provider'] ?? null) === $provider && is_array($state['sales_filters'] ?? null)
                && is_array($state['messages'] ?? null) && array_is_list($state['messages'])
                && count($state['messages']) <= self::TURNS * 2 && count($state['messages']) % 2 === 0) {
                $messages = [];
                foreach ($state['messages'] as $index => $entry) {
                    $role = $index % 2 === 0 ? 'user' : 'assistant';
                    if (! is_array($entry) || ($entry['role'] ?? null) !== $role || ! is_string($entry['content'] ?? null)) {
                        SalesReportQuestion::ask('Lịch sử trò chuyện không hợp lệ. Bấm dấu + để bắt đầu lại.');
                    }
                    $messages[] = ['role' => $role, 'content' => $entry['content']];
                }

                return new self($user->id, $provider, $state['sales_filters'], $messages);
            }
        } catch (DecryptException|\JsonException) {
            // Không dùng lịch sử không xác thực hoặc bỏ bộ lọc rồi tự tra rộng hơn.
        }

        SalesReportQuestion::ask('Cuộc trò chuyện đã hết hiệu lực. Bấm dấu + để bắt đầu lại.');
    }

    /** @return array{kind:string,message:string,needs_period:bool,context:string} */
    public function chat(string $question, string $message, bool $needsPeriod = false): array
    {
        $messages = $this->messages;
        $messages[] = ['role' => 'user', 'content' => mb_substr($question, 0, 900)];
        $messages[] = ['role' => 'assistant', 'content' => mb_substr($message, 0, 900)];

        return [
            'kind' => 'chat',
            'message' => $message,
            'needs_period' => $needsPeriod,
            'context' => $this->encode($this->filters, array_slice($messages, -2 * self::TURNS)),
        ];
    }

    /** @param array<string,mixed> $filters */
    public function reportContext(array $filters): string
    {
        // Bộ lọc và mã tham chiếu của bảng ở lại CRM. Không gửi lại nguồn hoặc kết quả.
        return $this->encode($filters, []);
    }

    /**
     * @param  array<string,mixed>  $filters
     * @param  list<array{role:string,content:string}>  $messages
     */
    private function encode(array $filters, array $messages): string
    {
        do {
            $token = Crypt::encryptString(json_encode([
                'user' => $this->userId, 'provider' => $this->provider,
                'expires' => now()->addMinutes(30)->timestamp,
                'sales_filters' => $filters, 'messages' => $messages,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if (strlen($token) <= self::MAX_TOKEN_LENGTH) {
                return $token;
            }
            if (! empty($filters['positions'])) {
                unset($filters['positions']);
            } elseif ($messages) {
                $messages = array_slice($messages, 2);
            } else {
                throw new \LengthException('Ngữ cảnh trò chuyện quá dài.');
            }
        } while (true);
    }
}
