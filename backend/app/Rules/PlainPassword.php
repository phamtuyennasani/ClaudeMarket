<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Mật khẩu chỉ gồm chữ không dấu, số và ký hiệu trên bàn phím: không khoảng trắng,
 * không chữ có dấu tiếng Việt. Cùng luật với ô nhập mật khẩu của CRM (usePasswordGuard.ts),
 * áp dụng khi đặt mật khẩu mới, không áp dụng lúc đăng nhập.
 */
class PlainPassword implements ValidationRule
{
    public const MESSAGE = 'Mật khẩu không được có khoảng trắng hoặc chữ có dấu.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^[\x21-\x7E]*$/', $value) !== 1) {
            $fail(self::MESSAGE);
        }
    }
}
