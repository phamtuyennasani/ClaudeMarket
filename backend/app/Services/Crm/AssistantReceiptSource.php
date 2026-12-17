<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\Supplier;
use App\Support\Qty;
use Illuminate\Support\Str;

/** Đối chiếu bản trích của mô hình với số lượng viết rõ trong tin nhắn. Không chọn công cụ và không tạo dòng hàng bằng mẫu câu. */
final class AssistantReceiptSource
{
    public static function validDate(string $date): bool
    {
        return preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * @param  array<string,mixed>  $fields
     * @return array<string,mixed>
     */
    public static function check(array $fields, ?string $text): array
    {
        $warnings = [];
        $read = [];
        $lines = $fields['lines'] ?? [];
        if (isset($fields['receipt_date']) && ! self::validDate($fields['receipt_date'])) {
            unset($fields['receipt_date']);
        }
        $common = trim($fields['supplier'] ?? '');
        unset($fields['supplier']);
        $catalog = null;
        foreach ($lines as $i => &$line) {
            $index = $i + 1;
            $source = trim($line['source'] ?? '');
            $unclear = $line['unclear'] ?? [];
            // Dù mô hình vừa đoán vừa báo chưa rõ, không chọn sẵn giá trị đó trên phiếu.
            foreach ($unclear as $field) {
                if ($field === 'price') {
                    unset($line['default_sale_price'], $line['bao_price'], $line['cost_price']);
                } elseif ($field === 'product') {
                    unset($line['product'], $line['variant']);
                } else {
                    unset($line[$field]);
                }
            }
            $line = self::separateGarden($line, $catalog);
            $supplier = in_array('supplier', $line['unclear'] ?? [], true) ? '' : trim($line['supplier'] ?? $common);
            if (preg_match('/\bvườn mới\b/iu', $source.' '.($line['note'] ?? '')) || preg_match('/^(?:vườn mới|nhà vườn mới|xe .+|nhà xe .+)$/iu', $supplier)) {
                unset($line['supplier']);
                if (! str_contains(mb_strtolower($fields['warnings'] ?? ''), 'nhà cung cấp')) {
                    $warnings[] = 'Dòng '.$index.' cần xác nhận tên nhà cung cấp.';
                }
            } elseif ($supplier !== '') {
                $line['supplier'] = $supplier;
            }
            $line = self::identifyProduct($line);
            if (mb_strtolower(trim($line['packaging'] ?? '')) === 'b') {
                $line['packaging'] = 'bịch';
            }
            if (preg_match('/\bkế\s+(lớn|trung|nhỏ)\b/iu', $source.' '.($line['packaging'] ?? ''), $m)) {
                $line['wording']['packaging'] = $m[0];
                unset($line['packaging']);
                if (! str_contains(mb_strtolower($fields['warnings'] ?? ''), mb_strtolower($m[0]))) {
                    $warnings[] = 'Dòng '.$index.' có chữ “'.$m[0].'”. Bạn kiểm tra và chọn lại quy cách nhé.';
                }
            }
            $qty = Qty::milli($line['quantity'] ?? null);
            $read[] = $qty;
            $quoted = self::quantities($source);
            if ($qty && $quoted && ! in_array($qty, $quoted, true)) {
                unset($line['quantity']);
                $warnings[] = 'Dòng '.$index.' có số lượng chưa khớp phần trích. Bạn kiểm tra lại nguồn nhé.';
            }
        }
        unset($line);
        if ($text !== null) {
            $amounts = self::quantities($text);
            // Chỉ so toàn bộ khi nhận ra đủ đơn vị. Không tự bỏ dòng hay sửa số khi có chênh lệch.
            if ($amounts && count($amounts) >= count($read) && $amounts !== $read) {
                $warnings[] = 'Các lượng hàng mình nhận ra trong tin nhắn chưa khớp với bản soạn. Bạn đối chiếu số lượng và thứ tự từng phần, nhất là các phần có dấu + nhé.';
            }
        }
        $fields['lines'] = $lines;
        if ($warnings) {
            $fields['warnings'] = implode("\n", array_unique(array_filter([$fields['warnings'] ?? '', ...$warnings])));
        }

        return $fields;
    }

    /**
     * Có lúc model ghép tên nhà vườn vào tên hàng hoặc loại. Chỉ tách nếu có căn cứ
     * từ tên vườn được trích riêng hoặc danh mục. Kiểm tra tại CRM trước khi tra trí nhớ.
     *
     * @param  array<string,mixed>  $line
     * @param  array<string,array<string,bool>>|null  $catalog
     * @return array<string,mixed>
     */
    private static function separateGarden(array $line, ?array &$catalog): array
    {
        $product = Str::squish($line['product'] ?? '');
        if (! preg_match('/^(?:su su|susu|su)(?: (.+))?$/iu', $product, $parts)) {
            return $line;
        }
        $tail = $parts[1] ?? '';
        $variant = Str::squish($line['variant'] ?? '');
        $name = $tail !== '' ? $tail : $variant;
        if ($name === '' || mb_strtolower($name) === 'hào') {
            return $line;
        }
        // Giữ các loại hàng có tên dễ trùng tên người, kể cả khi có nhà vườn tên Bình.
        if (preg_match('/^(?:vip|bình|tơ|bói|bối|cột dây)$/iu', $name)) {
            if ($tail !== '' && ($variant === '' || mb_strtolower($variant) === mb_strtolower($tail))) {
                $line['product'] = 'Su su';
                $line['variant'] = $tail;
            }

            return $line;
        }
        if (preg_match('/^sơn .+$/iu', $name)) {
            $line['marking'] ??= $name;
            $line['product'] = 'Su su';
            if ($tail === '' || $variant === $name) {
                unset($line['variant']);
            }

            return $line;
        }
        $key = static fn (string $s): string => mb_strtolower(Str::squish($s));
        $garden = static fn (string $s): string => (string) preg_replace('/^(?:nhà vườn|vườn|nhà cung cấp|ncc) /u', '', $key($s));
        $supplier = trim($line['supplier'] ?? '');
        if ($supplier === '' || $garden($name) !== $garden($supplier)) {
            $catalog ??= [
                'gardens' => array_fill_keys(Supplier::where('is_active', true)->pluck('name')->map($garden)->all(), true),
                'products' => array_fill_keys(Product::where('is_active', true)->pluck('name')->map($key)->all(), true),
            ];
            $known = isset($catalog['gardens'][$garden($name)]);
            $full = isset($catalog['products'][$key('Su su '.$name)]) || isset($catalog['products'][$key('Su '.$name)]) || isset($catalog['products'][$key('Susu '.$name)]);
            if (! $known && ($full || $supplier !== '')) {
                return $line;
            }
            if (! $known || $full || $supplier !== '' || in_array('supplier', $line['unclear'] ?? [], true)) {
                $line['source'] ??= $tail !== '' ? $product : $product.' '.$variant;
                $line['unclear'] = array_values(array_unique([...($line['unclear'] ?? []), 'product', 'supplier']));
                unset($line['product'], $line['variant'], $line['supplier'], $line['wording']['product'], $line['wording']['supplier']);

                return $line;
            }
            $line['supplier'] = $name;
        }
        $line['product'] = 'Su su';
        if ($garden($variant) === $garden($name)) {
            unset($line['variant']);
        }

        return $line;
    }

    /**
     * Tên đối chiếu là tên của loại hàng. Không quy về sản phẩm gốc nếu thiếu loại đó trong danh mục.
     *
     * @param  array<string,mixed>  $line
     * @return array<string,mixed>
     */
    private static function identifyProduct(array $line): array
    {
        $product = Str::ucfirst(Str::squish($line['product'] ?? ''));
        if (in_array(mb_strtolower($product), ['su', 'susu', 'su su'], true)) {
            $product = 'Su su';
        }
        $variant = Str::squish($line['variant'] ?? '');
        if (mb_strtolower($variant) === 'vip') {
            $variant = 'VIP';
        }
        if ($product !== '' && $variant !== '') {
            $line['variant'] = $variant;
            // Một số model đã ghép tên gốc và loại hàng trong một hoặc cả hai trường.
            if (str_starts_with(mb_strtolower($variant), mb_strtolower($product).' ')) {
                $variant = mb_substr($variant, mb_strlen($product) + 1);
                $line['variant'] = $variant;
            }
            if (! str_ends_with(' '.mb_strtolower($product), ' '.mb_strtolower($variant))) {
                $line['base_product'] = $product;
                $product .= ' '.$variant;
            } elseif (mb_strlen($product) > mb_strlen($variant)) {
                $line['base_product'] = mb_substr($product, 0, -mb_strlen($variant) - 1);
            }
        }
        if ($product !== '') {
            $line['product'] = $product;
        }
        $marking = Str::squish($line['marking'] ?? '');
        $note = trim($line['note'] ?? '');
        if ($marking !== '' && ! str_contains(mb_strtolower($note), mb_strtolower($marking))) {
            $line['note'] = $note === '' ? $marking : $marking.', '.$note;
        }

        return $line;
    }

    /** @return list<int> */
    private static function quantities(string $text): array
    {
        preg_match_all('/(?<![\p{L}\d.,])(\d{1,7}(?:[.,]\d{1,3})?)\s*(?:b|bịch|bich|thùng|thung|kết|kế|két|sọt|bao|bó|túi)(?![\p{L}\d])/iu', $text, $matches);

        return array_map(static fn (string $n): int => Qty::milli(str_replace(',', '.', $n)), $matches[1]);
    }
}
