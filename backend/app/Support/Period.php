<?php

namespace App\Support;

use App\Models\Shift;
use Illuminate\Support\Collection;

/**
 * Khoảng thời gian đang xem của danh sách đơn và báo cáo: một ca, hoặc các ca có ngày làm việc
 * nằm trong một khoảng ngày. Dựng bằng App\Services\PeriodService.
 */
final class Period
{
    /**
     * @param  'shift'|'range'  $kind  shift khi đang xem đúng một ca
     * @param  'shift'|'7d'|'30d'|null  $range  khoảng đặt sẵn, null khi xem theo shift_id hoặc from, to
     * @param  Collection<int, Shift>  $shifts  các ca trong khoảng, ngày làm việc tăng dần
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?Shift $shift,
        public readonly ?string $range,
        public readonly string $from,
        public readonly string $to,
        public readonly Collection $shifts,
    ) {}

    public function isShift(): bool
    {
        return $this->kind === 'shift';
    }

    /** @return array<int, int> */
    public function shiftIds(): array
    {
        return $this->shifts->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /** @return array{kind: string, shift_id: int|null, range: string|null, from: string, to: string, shifts_count: int} */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'shift_id' => $this->shift?->id,
            'range' => $this->range,
            'from' => $this->from,
            'to' => $this->to,
            'shifts_count' => $this->shifts->count(),
        ];
    }
}
