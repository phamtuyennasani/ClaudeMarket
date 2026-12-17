<?php

namespace App\Services\Crm;

use App\Models\User;

/**
 * Chế độ đọc kết quả thật rồi mới trả lời. Chủ CRM đã đồng ý cho dịch vụ AI đọc tên và số liệu
 * trong phạm vi người hỏi được xem. Mỗi câu hỏi tạo một đối tượng riêng.
 * Không gửi token, mã nội bộ, đường dẫn, nút thao tác, số điện thoại hay cấu hình tài khoản.
 */
final class AssistantReasoning
{
    /** Số vòng đọc dữ liệu cho một câu hỏi, gồm cả vòng đầu. */
    public const READ_ROUNDS = 3;

    public const MAX_TABLES = 8;

    /** Hạn chót của cả câu hỏi và của từng lượt gọi AI, tính bằng giây. */
    public const DEADLINE = 85;

    public const CALL_SECONDS = 36;

    public const MIN_SECONDS = 5;

    public const TEXT = 1800;

    private const ROWS = 40;

    private const BYTES = 30000;

    /** Mục chỉ hiển thị trong CRM. AI chỉ biết bảng đã hiện, không nhận nội dung. */
    private const WITHHELD = ['account', 'devices', 'settings', 'team', 'staff', 'transfers'];

    /** @var list<array<string,mixed>> */
    private array $tables = [];

    /** @var array<string,true> */
    private array $seen = [];

    /** @var array<string,mixed>|null */
    private ?array $access = null;

    /** Mã các vựa người hỏi được xem. null là mọi vựa.
     *
     * @var list<string>|null
     */
    private ?array $stalls = null;

    private string $question = '';

    /** Thông tin kèm theo ngoài các bảng, ví dụ trạng thái của lượt điều tra.
     *
     * @var array<string,mixed>
     */
    private array $frame = [];

    public static function enabled(): bool
    {
        return AssistantAgentTools::enabled() && (bool) config('market.mam_reason');
    }

    /** @return array<string,mixed> */
    public static function tool(): array
    {
        return AssistantAgentTools::tool('crm_answer',
            'Trả lời người dùng khi các bảng trong results đã đủ căn cứ. Chỉ gọi một mình, không ghép với công cụ đọc.', [
                'text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => self::TEXT,
                    'description' => 'Câu trả lời bằng tiếng Việt, văn bản thuần, dùng số và tên có trong results.'],
                'next' => ['type' => 'string', 'minLength' => 4, 'maxLength' => 120,
                    'description' => 'Một câu hỏi tra cứu tiếp theo có ích, viết như lời người dùng sẽ gõ. Bỏ nếu không cần.'],
            ], ['text']);
    }

    /** Quyền và phạm vi phải giữ nguyên qua mọi vòng đọc của cùng một câu hỏi. */
    public function guard(User $actor): void
    {
        $ids = CrmAccess::stallIds($actor);
        if ($ids !== null) {
            sort($ids);
        }
        $access = [
            'id' => $actor->id, 'role' => $actor->role->value, 'scope' => $ids,
            'permissions' => CrmAccess::levels($actor), 'cost' => CrmAccess::seesCost($actor),
        ];
        if ($this->access === null) {
            $this->access = $access;
            $this->stalls = $ids === null ? null : array_values(array_column(CrmAccess::stalls($actor), 'code'));
        }
        abort_unless($this->access === $access && self::enabled(), 403);
    }

    /**
     * Bỏ lượt đọc trùng với lượt đã chạy trong câu hỏi này.
     *
     * @param  list<array{string,array<string,mixed>}>  $steps
     * @return list<array{string,array<string,mixed>}>
     */
    public function fresh(array $steps): array
    {
        $new = [];
        foreach ($steps as [$tool, $params]) {
            $sorted = $params;
            ksort($sorted);
            $key = $tool.json_encode($sorted, JSON_THROW_ON_ERROR);
            if (isset($this->seen[$key]) || count($this->tables) + count($new) >= self::MAX_TABLES) {
                continue;
            }
            $this->seen[$key] = true;
            $new[] = [$tool, $params];
        }

        return $new;
    }

    public function count(): int
    {
        return count($this->tables);
    }

    /**
     * @param  array<string,mixed>  $params
     * @param  array<string,mixed>  $answer
     */
    public function observe(string $tool, array $params, array $answer): void
    {
        $table = match ($answer['kind']) {
            'report' => self::report($answer),
            'analysis' => self::analysis($answer),
            default => self::lookup($answer),
        };
        $this->tables[] = ['id' => 'T'.(count($this->tables) + 1), 'tool' => $tool, 'asked' => $params] + $table;
    }

    /**
     * Nguồn CRM đã dựng sẵn thay cho bảng tra cứu, ví dụ bản tin định kỳ.
     *
     * @param  array<string,mixed>  $data
     */
    public function source(string $tool, array $data): void
    {
        array_walk_recursive($data, static function (mixed &$value): void {
            $value = is_string($value) ? self::mask($value) : $value;
        });
        $this->tables[] = ['id' => 'T'.(count($this->tables) + 1), 'tool' => $tool] + $data;
    }

    /** @param array<string,mixed> $extra */
    public function frame(array $extra): void
    {
        $this->frame = $extra + $this->frame;
    }

    /**
     * @param  array<string,mixed>  $params
     * @param  list<string>  $candidates  Tên gần giống trong phạm vi người hỏi được xem, khi lỗi là tên chưa khớp.
     */
    public function failed(string $tool, array $params, string $message, array $candidates = []): void
    {
        $this->tables[] = ['id' => 'T'.(count($this->tables) + 1), 'tool' => $tool, 'asked' => $params,
            'error' => mb_substr(self::mask($message), 0, 300)] + ($candidates ? ['candidates' => array_map(self::mask(...), $candidates)] : []);
    }

    /** Tin nhắn của lượt đọc kết quả. Bảng dài được cắt bớt dòng cuối và đánh dấu truncated. */
    public function payload(string $question, int $readsLeft): string
    {
        $this->question = $question;
        for ($pass = 0; ; $pass++) {
            $json = json_encode(['question' => mb_substr($question, 0, 900), 'reads_left' => $readsLeft]
                + ($this->stalls === null ? [] : ['visible_stalls' => $this->stalls]) + $this->frame + ['results' => $this->tables],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (strlen($json) <= self::BYTES || $pass >= 16 || ! $this->shrink()) {
                return $json;
            }
        }
    }

    /**
     * Số trong lời đáp không có sẵn trong bảng hay câu hỏi. Thường là số AI tự cộng, chia hoặc làm tròn.
     *
     * @return list<string>
     */
    public function derived(string $text): array
    {
        $known = [];
        $walk = static function (mixed $value) use (&$walk, &$known): void {
            if (is_array($value)) {
                foreach ($value as $part) {
                    $walk($part);
                }
            } elseif (is_int($value) || is_float($value)) {
                $known[] = abs((float) $value);
            } elseif (is_string($value)) {
                if (is_numeric($value)) {
                    $known[] = abs((float) $value);
                }
                foreach (self::figures($value) as [, $number]) {
                    $known[] = $number;
                }
            }
        };
        $walk($this->tables);
        // Số có sẵn trong thẻ hiểu biết hay khung điều tra cũng là số CRM đưa, không phải AI tự tính.
        $walk($this->frame);
        $walk($this->question);

        $found = [];
        foreach (self::figures($text) as [$shown, $number, $tolerance]) {
            foreach ($known as $value) {
                if (abs($value - $number) <= $tolerance + 1e-6) {
                    continue 2;
                }
            }
            $found[$shown] = true;
        }

        return array_slice(array_keys($found), 0, 4);
    }

    /**
     * Ghi chú hiển thị dưới lời đáp: số do AI tự tính và cảnh báo của các bảng.
     *
     * @return list<string>
     */
    public function notes(string $text): array
    {
        $notes = [];
        $derived = $this->derived($text);
        if ($derived) {
            $notes[] = 'Số Mầm tự tính hoặc làm tròn từ bảng: '.implode(', ', $derived).'. Bạn mở số liệu để đối chiếu khi cần.';
        }
        foreach ($this->tables as $table) {
            foreach ($table['warnings'] ?? [] as $warning) {
                $notes[] = $warning;
            }
            if (! empty($table['open_shifts'])) {
                $notes[] = 'Có ca đang mở, số liệu có thể thay đổi.';
            }
        }

        return array_slice(array_values(array_unique($notes)), 0, 4);
    }

    /** Lời đáp là văn bản thuần. Bỏ ký tự điều khiển và dấu Markdown thường gặp. */
    public static function clean(mixed $text): ?string
    {
        if (! is_string($text)) {
            return null;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n]+/u', '', $text) ?? '';
        $text = preg_replace(['/\*\*(.+?)\*\*/su', '/^#{1,6}\s+/mu', '/^[ \t]*[*•][ \t]+/mu', '/`+/'], ['$1', '', '- ', ''], $text) ?? '';
        $text = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $text) ?? '') ?? '');

        return mb_strlen($text) < 2 ? null : mb_substr($text, 0, self::TEXT);
    }

    public static function suggestion(mixed $next): ?string
    {
        if (! is_string($next)) {
            return null;
        }
        $next = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}]+/u', ' ', $next) ?? '') ?? '');

        return mb_strlen($next) < 4 ? null : mb_substr($next, 0, 120);
    }

    /**
     * Số từ 1.000 trở lên kèm sai số do cách viết. Bỏ ngày, giờ, tỷ lệ phần trăm và năm.
     *
     * @return list<array{string,float,float}>
     */
    private static function figures(string $text): array
    {
        $text = preg_replace([
            '/\d{4}-\d{1,2}-\d{1,2}/', '/\d{1,2}[\/\-]\d{1,2}(?:[\/\-]\d{2,4})?/', '/\d{1,2}:\d{2}(?::\d{2})?/',
        ], ' ', $text) ?? '';
        if (! preg_match_all('/(?<![\p{L}\d.,])(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?(?:\s*(tỷ|tỉ|triệu|tr|nghìn|ngàn|k)(?![\p{L}\d]))?(\s*%)?/iu', $text, $matches, PREG_SET_ORDER)) {
            return [];
        }
        $figures = [];
        foreach ($matches as $match) {
            if (($match[4] ?? '') !== '') {
                continue;
            }
            $whole = $match[1];
            $decimals = $match[2] ?? '';
            $unit = mb_strtolower($match[3] ?? '');
            $scale = match ($unit) {
                'tỷ', 'tỉ' => 1e9, 'triệu', 'tr' => 1e6, 'nghìn', 'ngàn', 'k' => 1e3, default => 1,
            };
            $plain = ! str_contains($whole, '.') && $decimals === '' && $unit === '';
            $number = (float) (str_replace('.', '', $whole).($decimals === '' ? '' : '.'.$decimals)) * $scale;
            if ($number < 1000 || ($plain && $number >= 1900 && $number <= 2100)) {
                continue;
            }
            $tolerance = $decimals !== '' || $unit !== '' ? 0.5 * $scale / (10 ** strlen($decimals)) : 0.5;
            $figures[] = [trim($match[0]), $number, $tolerance];
        }

        return $figures;
    }

    /** @param array<string,mixed> $answer
     * @return array<string,mixed>
     */
    private static function report(array $answer): array
    {
        $filters = $answer['filters'];
        $groups = [];
        $cut = false;
        foreach ($answer['sections'] as $section) {
            $rows = array_slice($section['rows'], 0, self::ROWS);
            $cut = $cut || count($rows) < $section['count'];
            $groups[] = self::compact(['unit' => $section['unit'], 'total_quantity' => $section['quantity'], 'count' => $section['count']])
                + ['rows' => array_map(self::row(...), $rows)];
        }

        return self::compact([
            'title' => $answer['title'], 'metric' => $answer['metric'], 'scope' => $answer['scope'], 'slot' => $answer['slot'],
            'period' => in_array($filters['group'], ['stock', 'debt'], true) ? 'hiện tại' : $filters['from'].' đến '.$filters['to'],
            'as_of' => $answer['as_of'], 'open_shifts' => $answer['open_shifts'] ?: null,
            'summary' => $answer['summary'] ? self::row($answer['summary']) : null,
            'groups' => $groups ?: null, 'warnings' => $answer['warnings'] ?: null, 'truncated' => $cut ?: null,
        ]);
    }

    /** @param array<string,mixed> $answer
     * @return array<string,mixed>
     */
    private static function analysis(array $answer): array
    {
        $rows = [];
        foreach (array_slice($answer['rows'], 0, self::ROWS) as $row) {
            $rows[] = self::row(self::compact(['label' => $row['label'], 'unit' => $row['unit']]) + $row['values']);
        }

        return self::compact([
            'title' => 'Phân tích '.mb_strtolower($answer['title']), 'scope' => $answer['scope'], 'slot' => $answer['slot'],
            'period' => $answer['from'].' đến '.$answer['to'], 'days' => $answer['days'],
            'compared_with' => $answer['compare_from'] ? $answer['compare_from'].' đến '.$answer['compare_to'] : null,
            'target_days' => $answer['target_days'], 'as_of' => $answer['as_of'],
            'columns' => array_column($answer['columns'], 'label', 'key'),
            'sort' => $answer['sort'], 'order' => $answer['ascending'] ? 'asc' : 'desc',
            'conditions' => $answer['conditions'] ?: null, 'total_rows' => $answer['total'],
            'rows' => $rows, 'warnings' => $answer['warnings'] ?: null,
            'truncated' => count($rows) < $answer['total'] ?: null,
        ]);
    }

    /** @param array<string,mixed> $answer
     * @return array<string,mixed>
     */
    private static function lookup(array $answer): array
    {
        $resource = $answer['resource'] ?? '';
        $shown = count($answer['rows'] ?? []);
        $base = self::compact([
            'title' => self::mask((string) ($answer['title'] ?? '')), 'resource' => $resource,
            'scope' => ($answer['scope'] ?? '') === '' ? null : $answer['scope'],
            'as_of' => $answer['as_of'] ?? null, 'count' => $answer['count'] ?? null,
            // Bảng có cột riêng như dự báo thì kèm nhãn cột để AI hiểu từng số.
            'columns' => empty($answer['columns']) ? null : array_column($answer['columns'], 'label', 'key'),
        ]);
        if (in_array($resource, self::WITHHELD, true)) {
            return $base + ['withheld' => true, 'rows_shown' => $shown];
        }
        $rows = [];
        if (! empty($answer['values'])) {
            foreach (array_slice($answer['values'], 0, self::ROWS) as $fact) {
                $rows[] = self::row($fact);
            }
        } else {
            foreach (array_slice($answer['rows'] ?? [], 0, self::ROWS) as $row) {
                $rows[] = self::compact([
                    'label' => self::text($row[0] ?? null, 200), 'detail' => self::text($row[1] ?? null, 600),
                ]);
            }
        }
        $total = $answer['total_groups'] ?? $answer['count'] ?? 0;
        $message = ($answer['message'] ?? null) === ($answer['title'] ?? null) ? null : $answer['message'] ?? null;

        return $base + self::compact([
            'message' => self::text($message, 400),
            'rows' => $rows ?: null, 'warnings' => ($answer['warnings'] ?? []) ?: null,
            // Danh sách tra cứu trong chat dừng ở 20 dòng.
            'truncated' => ($total > count($rows) || ($rows && $shown >= 20)) ?: null,
        ]);
    }

    /** Giữ nhãn và chỉ số của một dòng. Bỏ mã nội bộ, làm gọn số lẻ.
     *
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>
     */
    private static function row(array $row): array
    {
        $clean = [];
        foreach ($row as $key => $value) {
            if (in_array($key, ['id', 'product_id', 'customer_id', 'stall_id', 'link', 'links'], true) || is_array($value)) {
                continue;
            }
            $clean[$key] = match (true) {
                is_float($value) => is_finite($value) ? round($value, self::coarse((string) $key) ? 1 : 3) : null,
                is_string($value) => self::text($value, 200),
                default => $value,
            };
        }

        return $clean;
    }

    /** Tỷ lệ phần trăm và số ngày ước tính chỉ cần một số lẻ, tránh lời đáp kiểu "tăng 72,198%". */
    private static function coarse(string $key): bool
    {
        return str_ends_with($key, '_pct') || $key === 'days_left';
    }

    private static function text(mixed $value, int $limit): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr(self::mask($value), 0, $limit) : null;
    }

    private static function mask(string $text): string
    {
        return preg_replace('/(?<![\p{L}\d\-])(?:\+84|0)\d{9,10}(?!\d)/u', '[số điện thoại]', $text) ?? $text;
    }

    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private static function compact(array $data): array
    {
        return array_filter($data, static fn ($value) => $value !== null);
    }

    /** Cắt nửa số dòng của bảng dài nhất. Trả false khi không còn gì để cắt. */
    private function shrink(): bool
    {
        $target = null;
        $most = 5;
        foreach ($this->tables as $index => $table) {
            foreach ($table['groups'] ?? [['rows' => $table['rows'] ?? []]] as $group => $data) {
                if (count($data['rows']) > $most) {
                    $most = count($data['rows']);
                    $target = [$index, isset($table['groups']) ? $group : null];
                }
            }
        }
        if ($target === null) {
            return false;
        }
        [$index, $group] = $target;
        $keep = max(5, intdiv($most, 2));
        if ($group === null) {
            $this->tables[$index]['rows'] = array_slice($this->tables[$index]['rows'], 0, $keep);
        } else {
            $this->tables[$index]['groups'][$group]['rows'] = array_slice($this->tables[$index]['groups'][$group]['rows'], 0, $keep);
        }
        $this->tables[$index]['truncated'] = true;

        return true;
    }
}
