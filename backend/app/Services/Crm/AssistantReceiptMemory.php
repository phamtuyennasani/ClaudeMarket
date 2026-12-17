<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\ReceiptMemory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Từ điển riêng của chủ CRM. Chỉ học từ các lựa chọn trên phiếu đã xác nhận, sau bước trích của AI. */
final class AssistantReceiptMemory
{
    private const LABELS = ['product' => 'Sản phẩm', 'supplier' => 'Nhà vườn', 'packaging' => 'Quy cách'];

    private const NO_PACK = 'Không ghi quy cách';

    private static function normalize(string $word): string
    {
        $word = Str::squish($word);

        return mb_strtolower(class_exists(\Normalizer::class) ? (\Normalizer::normalize($word) ?: $word) : $word);
    }

    /** Bỏ các cụm chung chung, nội dung dài, giá, số điện thoại và chỉ dẫn. */
    private static function term(string $word): string
    {
        $word = Str::squish($word);
        if (mb_strlen($word) > 200 || ! preg_match('/\p{L}/u', $word)
            || ! preg_match('/^[\p{L}\p{M}\d ().,\/\-]+$/uD', $word)
            || preg_match('/\d{6}|\d\s*(?:k|đ|nghìn|ngàn|b|bịch|thùng|sọt|kế|kết|bao)\b|\b(?:giá|mật khẩu|api key|không rõ|chưa rõ|chưa biết|không biết|chưa xác định)\b/iu', $word)) {
            return '';
        }

        return $word;
    }

    /**
     * @param  array<string,mixed>  $line
     * @return array<string,string>
     */
    private static function words(array $line): array
    {
        $raw = $line['wording'] ?? [];
        $product = $line['product'] ?? $raw['product'] ?? '';
        if ($product !== '' && ! empty($line['marking']) && ! str_ends_with(self::normalize($product), self::normalize($line['marking']))) {
            $product .= ' '.$line['marking'];
        }
        $product = self::term($product);
        $supplier = $line['supplier'] ?? $raw['supplier'] ?? '';
        $note = ($line['note'] ?? '').' '.($line['source'] ?? '');
        if (preg_match('/^(?:vườn mới|nhà vườn mới|(?:nhà )?xe\b.*)$/iu', trim($supplier))) {
            $supplier = '';
        }
        // “Vườn mới” không phải biệt danh. Chỉ nhận ra nhóm này khi trùng cả hàng và xe có tên.
        if ($supplier === '' && $product !== '' && preg_match('/\bvườn mới\b/iu', $note)
            && preg_match('/\bxe\s+([\p{L}\p{M}]+(?: +[\p{L}\p{M}]+){0,3})(?:[,.()\n]|$)/iu', trim($line['note'] ?? ''), $m)) {
            $supplier = 'Vườn mới đi xe '.$m[1];
        }

        $supplier = self::term($supplier);
        $packaging = $raw['packaging'] ?? $line['packaging'] ?? '';
        // Khi tin chỉ ghi lượng, có thể nhớ quy cách riêng cho đúng cặp hàng và vườn.
        if ($packaging === '' && $product !== '' && $supplier !== '' && ! in_array('packaging', $line['unclear'] ?? [], true)) {
            $packaging = self::NO_PACK;
        }

        return array_filter(['product' => $product, 'supplier' => $supplier, 'packaging' => self::term($packaging)]);
    }

    private static function key(string $kind, string $word): string
    {
        return hash('sha256', $kind.'|'.self::normalize($word));
    }

    /** @param array<string,string> $words */
    private static function context(string $kind, array $words): string
    {
        return $words[$kind === 'supplier' ? 'product' : 'supplier'] ?? '';
    }

    /**
     * Một lượt đọc cho cả phiếu. Không đưa mã danh mục hoặc từ điển vào lời nhắc gửi nhà cung cấp.
     *
     * @param  array<string,mixed>  $fields
     * @return array<string,mixed>
     */
    public static function recall(User $actor, array $fields): array
    {
        if (! $actor->isOwner() || empty($fields['lines'])) {
            return $fields;
        }
        $sources = $keys = [];
        foreach ($fields['lines'] as $i => $line) {
            $words = self::words($line);
            if (! $words) {
                continue;
            }
            $sources[$i] = $words;
            foreach ($words as $kind => $word) {
                $keys[self::key($kind, $word)] = true;
            }
        }
        if (! $keys) {
            return $fields;
        }
        $entries = ReceiptMemory::query()->where('user_id', $actor->id)->whereIn('alias_hash', array_keys($keys))
            ->with(['product:id,name,is_active', 'supplier:id,code,name,is_active', 'packaging:id,product_id,label,base_qty,is_active'])->get();
        $groups = [];
        foreach ($entries as $entry) {
            $product = $entry->kind === 'packaging' ? $entry->product_id : 0;
            $groups[$entry->alias_hash][$product][] = $entry;
        }
        foreach ($sources as $i => $words) {
            $packHints = [];
            $memory = ['words' => $words, 'ticket' => Crypt::encryptString(json_encode([
                'admin' => $actor->id, 'receipt_words' => $words,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
            foreach ($words as $kind => $word) {
                $context = self::context($kind, $words);
                foreach ($groups[self::key($kind, $word)] ?? [] as $product => $items) {
                    $exact = array_filter($items, fn (ReceiptMemory $row): bool => self::normalize($row->context) === self::normalize($context));
                    if (! $exact && ($word === self::NO_PACK || str_starts_with(self::normalize($word), 'vườn mới đi xe '))) {
                        continue;
                    }
                    $ids = [];
                    foreach ($exact ?: $items as $item) {
                        $ids[] = $item->usable() ? $item->getAttribute($kind.'_id') : null;
                    }
                    // Không có ngữ cảnh khớp thì chỉ gợi ý khi tất cả cách dùng đều thống nhất.
                    $hint = ['id' => count(array_unique($ids)) === 1 ? $ids[0] : null, 'exact' => (bool) $exact];
                    if ($kind === 'packaging') {
                        $packHints[$product] = $hint;
                    } else {
                        $memory[$kind] = $hint;
                    }
                }
            }
            if ($packHints) {
                $memory['packaging'] = $packHints;
            }
            $fields['lines'][$i]['memory'] = $memory;
        }

        return $fields;
    }

    /**
     * Nguồn do máy chủ cấp. Đích chỉ được lấy từ sản phẩm, vườn và quy cách đã qua kiểm tra trên dòng phiếu.
     *
     * @param  array<string,mixed>  $choice
     * @return list<array<string,mixed>>
     */
    public static function choices(User $actor, array $choice, Product $product, Supplier $supplier, ProductPackaging $pack): array
    {
        abort_unless($actor->isOwner(), 403);
        try {
            $ticket = json_decode(Crypt::decryptString($choice['ticket']), true, 5, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $ticket = null;
        }
        $words = $ticket['receipt_words'] ?? [];
        if (($ticket['admin'] ?? null) !== $actor->id || ! $words || array_diff($choice['fields'], array_keys($words))) {
            throw ValidationException::withMessages(['draft' => 'Mình chưa xác minh được cách gọi ban đầu. Bạn đọc lại tin hoặc bỏ chọn ghi nhớ để tiếp tục nhé.']);
        }
        $changes = [];
        foreach ($choice['fields'] as $kind) {
            $context = self::context($kind, $words);
            $scope = $kind === 'packaging' ? (string) $product->id : '';
            $changes[] = [
                'kind' => $kind, 'alias' => $words[$kind], 'context' => $context,
                'alias_hash' => self::key($kind, $words[$kind]), 'scope_hash' => self::key($scope, $context),
                'product_id' => $kind !== 'supplier' ? $product->id : null,
                'supplier_id' => $kind === 'supplier' ? $supplier->id : null,
                'packaging_id' => $kind === 'packaging' ? $pack->id : null,
                'pack_milli' => $kind === 'packaging' ? $pack->base_qty : null,
                'target' => match ($kind) {
                    'supplier' => $supplier->code.' · '.$supplier->name,
                    'packaging' => $pack->label.' · '.$product->name,
                    default => $product->name,
                },
            ];
        }

        return $changes;
    }

    /**
     * Đối chiếu từng cách gọi trong cùng ngữ cảnh trước khi gộp các dòng của phiếu.
     *
     * @param  list<array<string,mixed>>  $choices
     * @return list<array<string,mixed>>
     */
    public static function plan(User $actor, array $choices, bool $lock): array
    {
        if (! $choices) {
            return [];
        }
        $existing = ReceiptMemory::query()->where('user_id', $actor->id)
            ->whereIn('alias_hash', array_unique(array_column($choices, 'alias_hash')))
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->keyBy(fn (ReceiptMemory $r): string => $r->alias_hash.$r->scope_hash);
        $changes = [];
        foreach ($choices as $choice) {
            $key = $choice['alias_hash'].$choice['scope_hash'];
            $kind = $choice['kind'];
            $column = $kind.'_id';
            if (isset($changes[$key]) && $changes[$key][$column] !== $choice[$column]) {
                // Hai đích cho cùng một cách gọi trên một phiếu. Không lấy dòng cuối làm mặc định.
                $choice[$column] = null;
                $choice['pack_milli'] = null;
                $choice['target'] = null;
            }
            $changes[$key] = $choice;
        }
        $plan = [];
        foreach ($changes as $key => $change) {
            $previous = $existing->get($key);
            $target = $change['target'];
            unset($change['target']);
            $context = $change['context'] !== '' ? ' ('.$change['context'].')' : '';
            $plan[] = [
                'id' => $previous?->id, 'revision' => $previous?->revision,
                'values' => $change,
                'description' => self::LABELS[$change['kind']].' “'.$change['alias'].'”'.$context.' → '.($target ?? 'Có nhiều cách hiểu, lần sau sẽ hỏi lại'),
            ];
        }

        return $plan;
    }

    /** @param list<array<string,mixed>> $plan */
    public static function save(User $actor, array $plan): void
    {
        if (! $plan) {
            return;
        }
        abort_unless($actor->isOwner(), 403);
        $rows = [];
        foreach ($plan as $item) {
            $rows[] = $item['values'] + ['user_id' => $actor->id, 'revision' => ($item['revision'] ?? 0) + 1];
        }
        ReceiptMemory::query()->upsert($rows, ['user_id', 'alias_hash', 'scope_hash'],
            ['alias', 'context', 'product_id', 'supplier_id', 'packaging_id', 'pack_milli', 'revision']);
    }

    /** @return array<string,mixed> */
    public static function listing(User $actor, int $page): array
    {
        abort_unless($actor->isOwner(), 403);
        $result = ReceiptMemory::query()->where('user_id', $actor->id)->with(['product', 'supplier', 'packaging'])
            ->latest('updated_at')->orderByDesc('id')->paginate(20, page: $page);
        $rows = [];
        foreach ($result->items() as $row) {
            $preview = self::preview($row);
            $rows[] = $preview + ['forget_token' => Crypt::encryptString(json_encode([
                'forget_receipt_alias' => $preview, 'actor' => $actor->id, 'expires' => now()->addMinutes(10)->timestamp,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
        }

        return ['rows' => $rows, 'total' => $result->total(), 'pages' => $result->lastPage()];
    }

    /** @return array<string,mixed> */
    private static function preview(ReceiptMemory $row): array
    {
        return [
            'id' => $row->id, 'revision' => $row->revision, 'kind' => self::LABELS[$row->kind],
            'alias' => $row->alias, 'context' => $row->context,
            'target' => $row->usable() ? $row->label() : 'Cần hỏi lại',
        ];
    }

    /** Chỉ dùng mã của đúng dòng đã hiển thị cho chủ CRM, kể cả khi tên đích đổi mà revision vẫn giữ nguyên. */
    public static function forget(User $actor, int $id, int $revision, #[\SensitiveParameter] string $token): void
    {
        try {
            $state = json_decode(Crypt::decryptString($token), true, 5, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $state = null;
        }
        if (($state['actor'] ?? null) !== $actor->id || ($state['expires'] ?? 0) <= now()->timestamp
            || ($state['forget_receipt_alias']['id'] ?? null) !== $id || ($state['forget_receipt_alias']['revision'] ?? null) !== $revision) {
            throw ValidationException::withMessages(['memory' => 'Bạn tải lại danh sách và xem lại cách gọi muốn quên nhé.']);
        }

        DB::transaction(function () use ($actor, $id, $revision, $state) {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->isOwner() && CrmAccess::canView($owner, 'reports_stall'), 403);
            AssistantTools::authorize($owner, 'receipt_create');
            $row = ReceiptMemory::query()->where('user_id', $owner->id)->whereKey($id)->where('revision', $revision)
                ->with(['product', 'supplier', 'packaging'])->lockForUpdate()->first();
            if (! $row || $state['forget_receipt_alias'] !== self::preview($row)) {
                throw ValidationException::withMessages(['memory' => 'Mục này đã thay đổi. Bạn mở lại danh sách để kiểm tra nhé.']);
            }
            $row->delete();
        });
    }
}
