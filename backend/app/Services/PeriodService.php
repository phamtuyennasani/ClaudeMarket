<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Shift;
use App\Models\Stall;
use App\Support\MarketTime;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Đọc tham số khoảng thời gian dùng chung của GET /sales và GET /reports/summary.
 *
 * Thứ tự ưu tiên: shift_id, rồi from và to, rồi range. Không có gì thì là ca đang mở.
 */
class PeriodService
{
    /** Khoảng ngày dài nhất được xem một lần, tính cả hai đầu. */
    public const MAX_DAYS = 366;

    public function __construct(private readonly ShiftService $shifts) {}

    public function fromRequest(Request $request, Stall $stall): Period
    {
        /** @var array{shift_id?: int|string|null, from?: string|null, to?: string|null, range?: string|null} $data */
        $data = $request->validate([
            'shift_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'range' => ['nullable', 'in:shift,7d,30d'],
        ], [
            'to.after_or_equal' => 'Đến ngày phải từ ngày bắt đầu trở đi.',
        ], [
            'shift_id' => 'ca',
            'from' => 'từ ngày',
            'to' => 'đến ngày',
            'range' => 'khoảng thời gian',
        ]);

        if (isset($data['shift_id'])) {
            return $this->forShift($stall, (int) $data['shift_id']);
        }

        if (isset($data['from'], $data['to'])) {
            return $this->forDates($stall, $data['from'], $data['to']);
        }

        return $this->forRange($stall, $data['range'] ?? 'shift');
    }

    /** Một ca của vựa, đang mở hoặc đã chốt. */
    public function forShift(Stall $stall, int $shiftId): Period
    {
        $shift = Shift::query()->where('stall_id', $stall->id)->find($shiftId);

        if ($shift === null) {
            throw new DomainException('Không tìm thấy ca này.', 'SHIFT_NOT_FOUND', 404);
        }

        $date = $shift->work_date->toDateString();

        return new Period('shift', $shift, null, $date, $date, collect([$shift]));
    }

    /**
     * Khoảng đặt sẵn: shift là ca đang mở, 7d là hôm nay và 6 ngày trước, 30d là hôm nay và 29 ngày trước.
     * Ca đang mở luôn được tính; ca đang mở cũ hơn đầu khoảng thì khoảng tính từ ngày của ca đó.
     *
     * @param  'shift'|'7d'|'30d'|string  $range
     */
    public function forRange(Stall $stall, string $range): Period
    {
        $current = $this->shifts->current($stall);
        $currentDate = $current->work_date->toDateString();

        if ($range === 'shift') {
            return new Period('shift', $current, 'shift', $currentDate, $currentDate, collect([$current]));
        }

        $to = MarketTime::today();
        $from = $to->subDays($range === '7d' ? 6 : 29);
        $shifts = $this->shiftsBetween($stall, $from->toDateString(), $to->toDateString());

        if (! $shifts->contains('id', $current->id)) {
            $shifts->push($current);
        }

        return new Period(
            'range',
            null,
            $range === '7d' ? '7d' : '30d',
            min($from->toDateString(), $currentDate),
            max($to->toDateString(), $currentDate),
            $shifts->sortBy(fn (Shift $s): array => [$s->work_date->toDateString(), $s->id])->values(),
        );
    }

    /** Các ca có ngày làm việc từ $from tới $to, tính cả hai đầu. */
    public function forDates(Stall $stall, string $from, string $to): Period
    {
        $days = CarbonImmutable::parse($from, MarketTime::tz())->diffInDays(CarbonImmutable::parse($to, MarketTime::tz()));

        if ($days >= self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'to' => sprintf('Chỉ xem được tối đa %d ngày một lần.', self::MAX_DAYS),
            ]);
        }

        return new Period('range', null, null, $from, $to, $this->shiftsBetween($stall, $from, $to));
    }

    /** @return Collection<int, Shift> */
    private function shiftsBetween(Stall $stall, string $from, string $to): Collection
    {
        // whereDate: SQLite lưu cột ngày kèm giờ, so chuỗi trực tiếp sẽ bỏ sót ca của ngày cuối.
        return Shift::query()
            ->where('stall_id', $stall->id)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->orderBy('work_date')
            ->orderBy('id')
            ->get();
    }
}
