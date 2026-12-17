<?php

namespace App\Support;

/**
 * So khớp tên đã bỏ dấu theo từng bậc, từ khớp nguyên văn đến gần đúng.
 * Chỉ trả về bậc chặt nhất có kết quả, nên tên khớp nguyên văn luôn thắng tên gần giống.
 */
final class NameMatch
{
    /** Từ xưng hô đứng đầu tên người, đã bỏ dấu. "a" và "c" là cách gõ tắt của anh, chị. */
    private const TITLES = ['co', 'chu', 'anh', 'chi', 'ba', 'ong', 'bac', 'di', 'cau', 'mo', 'thim', 'em', 'a', 'c'];

    /** Bỏ dấu, viết thường, đổi mọi ký tự không phải chữ số thành khoảng trắng. */
    public static function plain(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', VietText::fold($name)));
    }

    /** Phần tên sau từ xưng hô đầu, ví dụ "Cô Ba" thành "ba". Tên một từ giữ nguyên. */
    public static function core(string $name): string
    {
        $words = explode(' ', self::plain($name));

        return count($words) > 1 && in_array($words[0], self::TITLES, true)
            ? implode(' ', array_slice($words, 1))
            : implode(' ', $words);
    }

    /**
     * @template TKey of int|string
     *
     * @param  array<TKey,string>  $names  Khóa bản ghi và tên, có dấu hay không đều được.
     * @param  bool  $people  Tên người thì thử thêm bước bỏ từ xưng hô.
     * @return array{keys:list<TKey>,exact:bool}
     */
    public static function pick(string $query, array $names, bool $people = false): array
    {
        $q = self::plain($query);
        if ($q === '') {
            return ['keys' => [], 'exact' => false];
        }
        $core = $people ? self::core($q) : $q;
        $plain = array_map(self::plain(...), $names);

        $tiers = [static fn (string $n): bool => $n === $q];
        if ($people) {
            $tiers[] = static fn (string $n): bool => self::core($n) === $core;
        }
        $tiers[] = static fn (string $n): bool => self::contains($n, $q);
        if ($core !== $q) {
            $tiers[] = static fn (string $n): bool => self::contains($n, $core);
        }
        $tiers[] = static fn (string $n): bool => self::near($n, $q) || ($people && self::near(self::core($n), $core));

        foreach ($tiers as $index => $test) {
            $keys = array_keys(array_filter($plain, $test));
            if ($keys) {
                return ['keys' => $keys, 'exact' => $index === 0];
            }
        }

        return ['keys' => [], 'exact' => false];
    }

    /**
     * Vựa được gọi bằng mã hoặc tên, có hay không có từ chỉ nơi bán đứng trước: "A1", "sạp A1", "kho A1".
     * Tên khớp nguyên văn thắng tên chỉ khớp sau khi bỏ từ đứng trước.
     *
     * @template TKey of int|string
     *
     * @param  array<TKey,array{string,string}>  $places  Khóa bản ghi và cặp mã, tên.
     * @return list<TKey>
     */
    public static function places(string $query, array $places): array
    {
        $q = self::plain($query);
        if ($q === '') {
            return [];
        }
        $bare = self::bare($q);
        $exact = $loose = [];
        foreach ($places as $key => [$code, $name]) {
            $code = self::plain($code);
            $name = self::plain($name);
            if ($q === $code || $q === $name) {
                $exact[] = $key;
            } elseif ($bare === $code || $bare === self::bare($name)) {
                $loose[] = $key;
            }
        }

        return $exact ?: $loose;
    }

    /** Bỏ một từ chỉ nơi bán ở đầu, ví dụ "kho a1" thành "a1". Chỉ còn mỗi từ đó thì giữ nguyên. */
    private static function bare(string $plain): string
    {
        return (string) preg_replace('/^(?:(?:kho|quay|gian|cua) hang|vua|sap|kho|quay) (?=\S)/', '', $plain);
    }

    /** Cụm cần tìm xuất hiện trọn từ, liền nhau, trong tên. "ba" không khớp "bao". */
    private static function contains(string $name, string $phrase): bool
    {
        return str_contains(' '.$name.' ', ' '.$phrase.' ');
    }

    /** Sai một ký tự với tên từ 5 chữ, hai ký tự với tên từ 10 chữ. Tên ngắn hơn không đoán. */
    private static function near(string $name, string $query): bool
    {
        $length = strlen($query);
        if ($length < 5 || abs(strlen($name) - $length) > 2) {
            return false;
        }

        return levenshtein($name, $query) <= ($length >= 10 ? 2 : 1);
    }
}
