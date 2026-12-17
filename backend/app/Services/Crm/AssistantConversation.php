<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Ngữ cảnh do CRM ký và mã hóa. Lịch sử tùy chọn được quản lý riêng bởi AssistantHistory. */
final readonly class AssistantConversation
{
    private const TURNS = 6;

    public const MAX_TOKEN_LENGTH = 32768;

    /** Mở đầu của ghi chú thay cho lời đáp khi kết quả là bảng số hoặc bản soạn. */
    public const NOTE = '[Mầm đã ';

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
     * Giữ câu người dùng đã gõ sau một lượt trả bảng số hoặc bản soạn, để lượt sau hiểu “khách đó”, “món này”.
     * Lời đáp được thay bằng ghi chú chỉ nêu loại kết quả. Số liệu và tên trong bảng không vào lịch sử gửi AI.
     *
     * @param  list<array{role:string,content:string}>  $earlier
     * @param  array<string,mixed>  $answer
     */
    public function withTurn(array $earlier, string $question, array $answer): string
    {
        $earlier[] = ['role' => 'user', 'content' => mb_substr($question, 0, 900)];
        if (! empty($answer['brief']['reasoned'])) {
            // Chế độ đọc kết quả thật. Lời đáp AI đã viết được giữ lại để hỏi tiếp cho liền mạch.
            $earlier[] = ['role' => 'assistant', 'content' => mb_substr($answer['brief']['text'], 0, 900)];

            return $this->encode($this->filters, array_slice($earlier, -2 * self::TURNS));
        }
        $earlier[] = ['role' => 'assistant', 'content' => self::NOTE.match ($answer['kind'] ?? '') {
            'report' => 'hiển thị một bảng báo cáo',
            'analysis' => 'hiển thị một bảng phân tích',
            'lookup' => 'hiển thị một danh sách tra cứu',
            'batch' => 'hiển thị '.count($answer['results'] ?? []).' bảng số liệu',
            'draft', 'operation' => 'mở bản soạn để người dùng xem lại, chưa lưu gì',
            'chat' => 'trả lời bằng lời',
            default => 'trả kết quả',
        }.' trong CRM. Số liệu và tên riêng không nằm ở đây.]'];

        return $this->encode($this->filters, array_slice($earlier, -2 * self::TURNS));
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
            // Bỏ lượt cũ nhất trước. Vị trí trong bảng vừa xem cần cho câu hỏi tiếp “mặt hàng đứng đầu”.
            if (count($messages) > 2) {
                $messages = array_slice($messages, 2);
            } elseif (! empty($filters['positions'])) {
                unset($filters['positions']);
            } elseif ($messages) {
                $messages = [];
            } else {
                throw new \LengthException('Ngữ cảnh trò chuyện quá dài.');
            }
        } while (true);
    }
}
