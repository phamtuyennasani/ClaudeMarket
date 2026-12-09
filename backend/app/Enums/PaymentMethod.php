<?php

namespace App\Enums;

/** Hình thức khách trả phần tiền lúc mua: tiền mặt hay chuyển khoản. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tiền mặt',
            self::Transfer => 'Chuyển khoản',
        };
    }
}
