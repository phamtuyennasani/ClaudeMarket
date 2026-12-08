<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;

/**
 * Quy tắc chia tiền khách đưa lúc thanh toán. Chỉ nhận tiền mặt.
 *
 * Tiền khách đưa trả cho đơn này trước. Phần dư mới trừ vào nợ cũ của khách sỉ,
 * còn dư nữa thì trả lại khách. Khách lẻ phải trả đủ.
 */
final class PaymentCalculator
{
    /**
     * @param  int|null  $customerDebt  Nợ hiện tại của khách sỉ, null nếu là khách lẻ.
     * @return array{paid: int, debt: int, debt_payment: int, change: int, status: PaymentStatus}
     */
    public static function checkout(int $total, int $cashGiven, ?int $customerDebt): array
    {
        if ($customerDebt === null) {
            if ($cashGiven < $total) {
                throw DomainException::invalid(
                    'Khách lẻ phải trả đủ. Muốn ghi nợ thì chọn khách sỉ.',
                    'RETAIL_MUST_PAY_FULL',
                    ['total_amount' => $total, 'missing_amount' => $total - $cashGiven],
                );
            }

            return [
                'paid' => $total,
                'debt' => 0,
                'debt_payment' => 0,
                'change' => $cashGiven - $total,
                'status' => PaymentStatus::Paid,
            ];
        }

        $paid = min($cashGiven, $total);
        $surplus = $cashGiven - $paid;
        $debtPayment = min($surplus, max($customerDebt, 0));

        return [
            'paid' => $paid,
            'debt' => $total - $paid,
            'debt_payment' => $debtPayment,
            'change' => $surplus - $debtPayment,
            'status' => PaymentStatus::for($total, $paid),
        ];
    }
}
