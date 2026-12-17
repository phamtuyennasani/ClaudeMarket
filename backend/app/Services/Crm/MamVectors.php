<?php

namespace App\Services\Crm;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Tìm theo ngữ nghĩa cho thẻ hiểu biết, câu hỏi mẫu và sổ tay. Chỉ chạy khi đặt MAM_EMBED_MODEL
 * và dịch vụ AI đang kết nối có cổng /embeddings kiểu OpenAI. Không đặt thì Mầm chỉ so tên và từ khóa như trước.
 * Vector lưu trong CRM, so bằng PHP, đủ cho vài nghìn mục.
 */
final class MamVectors
{
    private const BATCH = 48;

    /** Số ký tự tối đa của một đoạn gửi đi tạo vector. */
    private const TEXT = 1200;

    private const SCAN = 1500;

    /** Vector của câu hỏi gần nhất, để một lượt hỏi chỉ gọi dịch vụ một lần.
     *
     * @var array<string,list<float>|null>
     */
    private static array $memo = [];

    public static function model(): string
    {
        return trim((string) config('market.mam_embed_model'));
    }

    public static function enabled(): bool
    {
        return MamCards::enabled() && self::model() !== '';
    }

    /** Ngưỡng giống nhau để coi là liên quan. Mỗi mô hình cho thang điểm khác nhau nên để trong cấu hình. */
    public static function threshold(): float
    {
        return (float) config('market.mam_embed_min');
    }

    /**
     * Vector của câu hỏi. Gọi trước khi mở phiên đọc để không giữ giao dịch trong lúc chờ dịch vụ.
     * Lỗi hay quá hạn thì trả null và Mầm so từ khóa như trước.
     *
     * @return list<float>|null
     */
    public static function query(string $text): ?array
    {
        $text = trim($text);
        if ($text === '' || ! self::enabled()) {
            return null;
        }
        $key = sha1(self::model().'|'.$text);
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }
        $vector = null;
        try {
            if (DB::table('mam_vectors')->where('model', self::model())->exists()) {
                $vector = self::embed([$text], 6)[0];
            }
        } catch (Throwable $error) {
            logger()->notice('mam.vectors.query_failed', ['type' => $error::class]);
        }

        return (self::$memo = [$key => $vector])[$key];
    }

    /**
     * Tạo vector cho các đoạn mới hoặc đã đổi nội dung, bỏ vector của mục không còn.
     *
     * @param  array<int|string,string>  $texts  Mã mục và đoạn văn của nó.
     * @return int Số đoạn vừa được tạo vector.
     */
    public static function sync(string $kind, array $texts): int
    {
        if (! self::enabled()) {
            return 0;
        }
        $model = self::model();
        $have = DB::table('mam_vectors')->where('kind', $kind)->get(['ref', 'model', 'text_hash'])->keyBy('ref');
        $todo = [];
        foreach ($texts as $ref => $text) {
            $row = $have[(string) $ref] ?? null;
            if (trim($text) !== '' && (! $row || $row->model !== $model || $row->text_hash !== sha1($text))) {
                $todo[(string) $ref] = $text;
            }
        }
        $gone = array_diff($have->keys()->map(strval(...))->all(), array_map(strval(...), array_keys($texts)));
        foreach (array_chunk($gone, 300) as $chunk) {
            DB::table('mam_vectors')->where('kind', $kind)->whereIn('ref', $chunk)->delete();
        }
        $done = 0;
        foreach (array_chunk($todo, self::BATCH, true) as $chunk) {
            $vectors = self::embed(array_values($chunk), 30);
            $rows = [];
            foreach (array_keys($chunk) as $index => $ref) {
                $rows[] = [
                    'kind' => $kind, 'ref' => (string) $ref, 'model' => $model, 'text_hash' => sha1($chunk[$ref]),
                    'vector' => base64_encode(pack('g*', ...$vectors[$index])), 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            DB::table('mam_vectors')->upsert($rows, ['kind', 'ref'], ['model', 'text_hash', 'vector', 'updated_at']);
            $done += count($rows);
        }

        return $done;
    }

    /** Tạo vector cho một mục vừa thêm. Lỗi thì bỏ qua, lần tính đêm sẽ làm lại. */
    public static function put(string $kind, string $ref, string $text): void
    {
        if (! self::enabled() || trim($text) === '') {
            return;
        }
        try {
            DB::table('mam_vectors')->upsert([[
                'kind' => $kind, 'ref' => $ref, 'model' => self::model(), 'text_hash' => sha1($text),
                'vector' => base64_encode(pack('g*', ...self::embed([$text], 6)[0])), 'created_at' => now(), 'updated_at' => now(),
            ]], ['kind', 'ref'], ['model', 'text_hash', 'vector', 'updated_at']);
        } catch (Throwable $error) {
            logger()->notice('mam.vectors.put_failed', ['type' => $error::class]);
        }
    }

    /**
     * Độ giống nhau giữa câu hỏi và từng mục trong phạm vi người hỏi được xem, cao trước.
     *
     * @param  list<int|string>  $refs
     * @param  list<float>|null  $query
     * @return array<string,float>
     */
    public static function rank(string $kind, array $refs, ?array $query): array
    {
        if ($query === null || ! $refs || ! self::enabled()) {
            return [];
        }
        $scores = [];
        foreach (array_chunk(array_slice(array_map(strval(...), $refs), 0, self::SCAN), 300) as $chunk) {
            foreach (DB::table('mam_vectors')->where('kind', $kind)->where('model', self::model())->whereIn('ref', $chunk)->get(['ref', 'vector']) as $row) {
                $vector = unpack('g*', (string) base64_decode((string) $row->vector, true)) ?: [];
                if (count($vector) !== count($query)) {
                    continue;
                }
                $score = 0.0;
                foreach ($query as $index => $value) {
                    $score += $value * $vector[$index + 1];
                }
                $scores[(string) $row->ref] = $score;
            }
        }
        arsort($scores);

        return $scores;
    }

    /**
     * Dò các mô hình tạo vector mà dịch vụ AI đang kết nối cho dùng, bằng một câu thử vô hại.
     *
     * @param  array{base_url:string,model:string,key:string}  $config
     * @return list<array{model:string,dimensions:int}>
     */
    public static function probe(#[\SensitiveParameter] array $config): array
    {
        $names = [];
        try {
            $listed = Http::withToken($config['key'])->timeout(15)->acceptJson()->get(ReportAiSettings::normalize($config['base_url']).'/models')->throw()->json('data');
            foreach (is_array($listed) ? $listed : [] as $item) {
                if (is_string($item['id'] ?? null) && preg_match('/embed|bge|e5-|gte-/i', $item['id'])) {
                    $names[] = $item['id'];
                }
            }
        } catch (Throwable) {
            // Dịch vụ không liệt kê mô hình thì thử các tên thường gặp.
        }
        $found = [];
        foreach (array_slice(array_unique([...$names, 'text-embedding-3-small', 'text-embedding-3-large']), 0, 8) as $name) {
            try {
                $found[] = ['model' => $name, 'dimensions' => count(self::embed(['kiểm tra kết nối'], 15, $name, $config)[0])];
            } catch (Throwable) {
                continue;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $texts
     * @param  array{base_url:string,model:string,key:string}|null  $config
     * @return list<list<float>> Vector đã chuẩn hóa độ dài, cùng thứ tự với đầu vào.
     */
    public static function embed(array $texts, int $timeout, ?string $model = null, #[\SensitiveParameter] ?array $config = null): array
    {
        $config ??= app(ReportAiSettings::class)->current();
        if ($config['key'] === '' || $config['base_url'] === '') {
            throw new RuntimeException('Chưa kết nối dịch vụ AI.');
        }
        $input = array_map(static fn (string $text): string => mb_substr($text, 0, self::TEXT), array_values($texts));
        $data = Http::withToken($config['key'])->timeout($timeout)->acceptJson()
            ->post(ReportAiSettings::normalize($config['base_url']).'/embeddings', ['model' => $model ?? self::model(), 'input' => $input])
            ->throw()->json('data');
        $vectors = [];
        foreach (is_array($data) ? $data : [] as $position => $item) {
            $values = $item['embedding'] ?? null;
            if (! is_array($values) || count($values) < 8) {
                continue;
            }
            $length = sqrt(array_sum(array_map(static fn ($value): float => (float) $value * (float) $value, $values)));
            $vectors[(int) ($item['index'] ?? $position)] = array_map(static fn ($value): float => $length > 0 ? (float) $value / $length : 0.0, array_values($values));
        }
        ksort($vectors);
        if (count($vectors) !== count($input)) {
            throw new RuntimeException('Dịch vụ không trả đủ vector.');
        }

        return array_values($vectors);
    }
}
