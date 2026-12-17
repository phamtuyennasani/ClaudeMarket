<?php

namespace App\Services\Crm;

/** Chỉ các trường chọn đích danh trong signal() được rời CRM. Tên và con số để dựng thẻ tại chỗ. */
final class AssistantEvidence
{
    private static function trend(int|float|null $now, int|float|null $before): string
    {
        if ($now === null || $before === null || ($now == 0 && $before == 0)) {
            return 'absent';
        }

        return match ($now <=> $before) {
            1 => 'up', -1 => 'down', default => 'flat',
        };
    }

    /**
     * @param  array<string,mixed>  $answer
     * @return array<string,mixed>
     */
    public static function signal(array $answer, string $tool, string $scope, string $ref, int $threshold): array
    {
        $metric = $answer['columns'][0]['key'];
        $before = array_values($answer['_evidence']);
        $signals = [];
        foreach (array_slice($answer['rows'], 0, 5) as $index => $row) {
            $v = $row['values'];
            $past = $before[$index];
            $trend = self::trend($v[$metric], $v['previous']);
            $result = ['trend' => $trend, 'magnitude' => match (true) {
                $v['growth_pct'] === null => 'no_ratio',
                abs($v['growth_pct']) >= 30 => 'large',
                abs($v['growth_pct']) >= 10 => 'medium',
                default => 'small',
            }];
            if ($answer['group'] === 'stall') {
                $result['ref'] = 'S'.($index + 1);
            }
            if (isset($v['expenses_total'])) {
                $result['expenses'] = self::trend($v['expenses_total'], $past['expenses_total'] ?? 0);
            }
            if (isset($v['orders_count'])) {
                $previousOrders = $past['orders_count'] ?? 0;
                $result['orders'] = self::trend($v['orders_count'], $previousOrders);
                if ($v['orders_count'] > 0 && $previousOrders > 0 && isset($v['revenue'], $past['revenue'])) {
                    $result['basket'] = self::trend($v['revenue'] / $v['orders_count'], $past['revenue'] / $previousOrders);
                }
            }
            if (isset($v['base_qty'])) {
                $result['volume'] = self::trend($v['base_qty'], $past['base_qty'] ?? 0);
            }
            if (isset($v['stock_qty'])) {
                $result['stock'] = match (true) {
                    $v['stock_qty'] <= 0 => 'empty',
                    $v['days_left'] === null => 'unknown',
                    $v['days_left'] < $threshold => 'low',
                    default => 'available',
                };
            }
            if (isset($v['debt_balance'])) {
                $result['balance'] = $v['debt_balance'] > 0 ? 'outstanding' : 'clear';
            }
            $signals[] = $result;
        }

        return [
            'ref' => $ref, 'tool' => $tool, 'scope' => $scope, 'metric' => $metric, 'group' => $answer['group'],
            'same_duration' => self::previousDays($answer) === $answer['days'], 'rows' => $signals,
        ];
    }

    /** @param array<string,mixed> $answer */
    private static function previousDays(array $answer): int
    {
        return (int) (new \DateTimeImmutable($answer['compare_from']))->diff(new \DateTimeImmutable($answer['compare_to']))->days + 1;
    }

    private static function fmt(int|float $value, string $metric, ?string $unit = null): string
    {
        if ($metric === 'base_qty') {
            $number = rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');

            return $number.' '.$unit;
        }

        return number_format($value, 0, ',', '.').($metric === 'orders_count' ? ' đơn' : 'đ');
    }

    /**
     * @param  array<string,mixed>  $answer
     * @return array{title:string,text:string,trend:string}
     */
    public static function finding(array $answer, int $threshold): array
    {
        $metric = $answer['columns'][0]['key'];
        $row = $answer['rows'][0] ?? null;
        $title = $answer['group'] === 'summary' ? $answer['columns'][0]['label'].' · '.$answer['scope'] : ($row['label'] ?? $answer['title']);
        $v = $row['values'] ?? [];
        if (! $row || ! isset($v[$metric], $v['previous'], $v['change'])) {
            return ['title' => $title, 'text' => 'Chưa đủ dữ liệu đối chiếu để kết luận.', 'trend' => 'absent'];
        }
        $trend = self::trend($v[$metric], $v['previous']);
        $past = array_values($answer['_evidence'])[0];
        $label = $answer['columns'][0]['label'];
        $total = $answer['group'] === 'summary';
        $text = match ($trend) {
            'down', 'up' => $label.($trend === 'up' ? ' tăng ' : ' giảm ').self::fmt(abs($v['change']), $metric, $row['unit'])
                .($v['growth_pct'] === null ? '' : ' ('.number_format(abs($v['growth_pct']), 1, ',', '.').'%)')
                .($total ? ', từ '.self::fmt($v['previous'], $metric, $row['unit']).($trend === 'up' ? ' lên ' : ' xuống ').self::fmt($v[$metric], $metric, $row['unit']) : '').'.',
            'flat' => $label.' không đổi ở mức '.self::fmt($v[$metric], $metric, $row['unit']).'.',
            default => $label.' bằng 0 ở cả hai kỳ. Chưa đủ cơ sở để giải thích biến động.',
        };
        $priorDays = self::previousDays($answer);
        if ($answer['days'] !== $priorDays && $answer['group'] === 'summary') {
            $text .= ' Hai kỳ dài khác nhau. Bình quân mỗi ngày từ '.self::fmt($v['previous'] / $priorDays, $metric)
                .' thành '.self::fmt($v[$metric] / $answer['days'], $metric).'.';
        }
        if ($metric === 'revenue' && $trend !== 'absent' && ($total || $answer['group'] === 'product')) {
            $text .= self::revenueDrivers($v, $past, $row['unit']);
        }
        if (in_array($metric, ['net_profit', 'net_collected'], true)) {
            $costChange = $v['expenses_total'] - ($past['expenses_total'] ?? 0);
            $text .= ' '.($metric === 'net_profit' ? 'Lợi nhuận trước chi phí' : 'Tổng tiền thu')
                .' '.self::movement($v['change'] + $costChange).', chi phí '.self::movement($costChange).'.';
        }
        if (isset($v['stock_qty']) && ($v['stock_qty'] <= 0 || ($v['days_left'] !== null && $v['days_left'] < $threshold))) {
            $text .= $v['stock_qty'] <= 0 ? ' Hiện đã hết hàng.' : " Tồn hiện tại ước tính đủ bán dưới $threshold ngày.";
            $text .= ' Chưa thể kết luận đã thiếu hàng trong kỳ.';
        } elseif (isset($v['stock_qty'])) {
            $text .= ' Hiện còn '.self::fmt($v['stock_qty'], 'base_qty', $row['unit']).'.';
        }
        if (($v['debt_balance'] ?? 0) > 0) {
            $text .= ' Dư nợ hiện tại '.self::fmt($v['debt_balance'], 'debt_balance').'.';
        }

        return ['title' => $title, 'text' => $text, 'trend' => $trend];
    }

    private static function movement(int|float $amount): string
    {
        if (round($amount) == 0) {
            return 'không đổi';
        }

        return ($amount > 0 ? 'tăng ' : 'giảm ').self::fmt(abs($amount), 'revenue');
    }

    /**
     * Chia đều phần tương tác giữa lượng và đơn giá. Hai phần cộng lại bằng chênh lệch doanh thu.
     *
     * @param  array<string,mixed>  $values
     * @param  array<string,mixed>  $past
     */
    private static function revenueDrivers(array $values, array $past, ?string $unit): string
    {
        $product = $unit !== null;
        $key = $product ? 'base_qty' : 'orders_count';
        $before = $past[$key] ?? 0;
        $now = $values[$key] ?? 0;
        $count = $product ? 'Lượng bán' : 'Số đơn';
        $price = $product ? 'đơn giá bình quân' : 'giá trị bình quân mỗi đơn';
        $volume = $count.' từ '.self::fmt($before, $key, $unit).' thành '.self::fmt($now, $key, $unit);
        if ($before <= 0 || $now <= 0) {
            return ' '.$volume.'.';
        }
        $beforePrice = $values['previous'] / $before;
        $nowPrice = $values['revenue'] / $now;
        if ($now == $before) {
            return ' '.$count.' giữ ở '.self::fmt($now, $key, $unit).', '.$price.' '.self::movement($nowPrice - $beforePrice).'.';
        }
        if (abs($beforePrice - $nowPrice) < 0.00001) {
            return ' '.$volume.', '.$price.' không đổi.';
        }
        $volumeEffect = round(($now - $before) * ($beforePrice + $nowPrice) / 2);
        $priceEffect = $values['change'] - $volumeEffect;

        return ' '.$volume.'. Tách theo mức bình quân, phần do '.($product ? 'lượng bán' : 'số đơn')
            .' '.self::movement($volumeEffect).', phần do '.$price.' '.self::movement($priceEffect).'.';
    }
}
