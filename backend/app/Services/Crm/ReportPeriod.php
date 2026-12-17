<?php

namespace App\Services\Crm;

use App\Support\MarketTime;
use Carbon\CarbonImmutable;

/** Chuyển tham số lịch của công cụ thành khoảng ngày bán, theo giờ chợ. */
final class ReportPeriod
{
    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $previous
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function resolve(array $args, array $previous): array
    {
        $today = MarketTime::today();
        $monday = $today->startOfWeek(CarbonImmutable::MONDAY);
        $month = $today->startOfMonth();
        $period = $args['period'] ?? null;
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'day_before_yesterday' => [$today->subDays(2), $today->subDays(2)],
            'this_week' => [$monday, $today],
            'last_week' => [$monday->subWeek(), $monday->subDay()],
            'this_month' => [$month, $today],
            'last_month' => [$month->subMonth(), $month->subDay()],
            'last_days' => isset($args['days']) ? [$today->subDays($args['days'] - 1), $today] : self::invalid(),
            'range' => [self::date($args['from'] ?? ''), self::date($args['to'] ?? '')],
            null => isset($previous['from'], $previous['to'])
                ? [self::date($previous['from']), self::date($previous['to'])]
                : ReportTools::clarify('period'),
            default => self::invalid(),
        };
        if ($from->gt($to) || $from->diffInDays($to) > 366 || $to->gt($today)) {
            self::invalid();
        }
        // Một số dịch vụ gửi cả kỳ tương đối, ngày cụ thể và số ngày.
        // Chỉ chấp nhận các thông tin bổ sung khi cùng chỉ một khoảng ngày bán.
        if ((isset($args['from']) && $args['from'] !== $from->toDateString())
            || (isset($args['to']) && $args['to'] !== $to->toDateString())
            || (isset($args['days']) && $args['days'] !== (int) $from->diffInDays($to) + 1)) {
            ReportTools::invalid('Ngày bắt đầu, ngày kết thúc hoặc số ngày mâu thuẫn với kỳ báo cáo.');
        }

        return [$from, $to];
    }

    private static function date(string $value): CarbonImmutable
    {
        if (! CarbonImmutable::hasFormat($value, 'Y-m-d')) {
            self::invalid();
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, MarketTime::tz());
        if (! $date || $date->year < 1000 || $date->toDateString() !== $value) {
            self::invalid();
        }

        return $date;
    }

    private static function invalid(): never
    {
        SalesReportQuestion::ask('Bạn chọn giúp mình khoảng thời gian tối đa một năm, kết thúc muộn nhất là hôm nay nhé.');
    }
}
