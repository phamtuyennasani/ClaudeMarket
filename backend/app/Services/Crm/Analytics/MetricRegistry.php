<?php

namespace App\Services\Crm\Analytics;

use App\Services\Crm\SalesReportQuestion;
use App\Support\Qty;

/** Tiền tính bằng đồng. Cộng lượng theo phần nghìn rồi mới đổi sang đơn vị hiển thị. */
final class MetricRegistry
{
    public const SALES = [
        'revenue', 'orders_count', 'profit', 'net_profit', 'sales_paid', 'collected', 'net_collected',
        'debt_collected', 'new_debt', 'expenses_total', 'cash_collected', 'transfer_collected', 'cash_refunded',
    ];

    public const LABELS = [
        'shift_count' => 'Số ca', 'stall_count' => 'Số vựa', 'due_amount' => 'Tiền chờ bàn giao',
        'customer_count' => 'Số khách', 'debt_balance' => 'Dư nợ hiện tại',
        'receipt_count' => 'Số phiếu', 'short_count' => 'Phiếu từng nhận thiếu',
        'lot_count' => 'Số lô', 'product_count' => 'Số mặt hàng', 'stock_qty' => 'Lượng tồn',
    ] + SalesReportQuestion::METRICS;

    public const DISTINCT = [
        'stall_count' => 'stall', 'receipt_count' => 'receipt', 'short_count' => 'short_receipt',
        'product_count' => 'product',
    ];

    public static function line(string $metric, int|float|null $value, string $unit = ''): string
    {
        $text = self::format($metric, $value, $unit);

        return match ($metric) {
            'shift_count','stall_count','product_count','lot_count','customer_count','receipt_count','orders_count' => $text,
            'short_count' => $text.' nhận thiếu',
            default => self::LABELS[$metric].' '.$text,
        };
    }

    public static function format(string $metric, int|float|null $value, string $unit = ''): string
    {
        if ($value === null) {
            return 'chưa đủ dữ liệu';
        }
        if ($metric === 'stock_qty') {
            return Qty::num((int) $value).' '.$unit;
        }
        $suffix = match ($metric) {
            'shift_count' => ' ca', 'orders_count' => ' đơn', 'stall_count' => ' vựa',
            'customer_count' => ' khách', 'short_count', 'receipt_count' => ' phiếu',
            'lot_count' => ' lô', 'product_count' => ' mặt hàng', default => ' đ',
        };

        return number_format($value, 0, ',', '.').$suffix;
    }

    /** @param array<string,mixed> $row */
    public static function matches(array $row, string $field, string $operator, int|float $threshold): bool
    {
        $value = $row[$field] ?? null;
        if ($value === null) {
            return false;
        }
        if ($field === 'stock_qty') {
            $threshold = Qty::milli($threshold);
        }

        return match ($operator) {
            'eq' => $value == $threshold, 'gt' => $value > $threshold,
            'gte' => $value >= $threshold, 'lt' => $value < $threshold, 'lte' => $value <= $threshold,
            default => false,
        };
    }
}
