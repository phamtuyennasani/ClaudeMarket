<?php

namespace App\Models;

use App\Support\VietText;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Ghi tên thì ghi luôn bản không dấu để tìm kiếm.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): array => ['name' => $value, 'search_name' => VietText::fold($value)],
        );
    }

    /** Mã kế tiếp dạng NCC-008. */
    public static function nextCode(): string
    {
        $max = 0;
        foreach (self::query()->pluck('code') as $code) {
            if (preg_match('/(\d+)$/', (string) $code, $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }

        return sprintf('NCC-%03d', $max + 1);
    }
}
