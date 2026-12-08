<?php

namespace App\Casts;

use App\Support\Qty;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cột decimal trong cơ sở dữ liệu thành số nguyên phần nghìn trong PHP.
 *
 * @implements CastsAttributes<int|null, int|float|string|null>
 */
class QtyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        return $value === null ? null : Qty::milli($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Qty::dec((int) $value);
    }
}
