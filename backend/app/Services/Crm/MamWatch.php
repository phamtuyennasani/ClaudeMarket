<?php

namespace App\Services\Crm;

use App\Enums\UserRole;
use App\Models\MamSchedule;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class MamWatch
{
    /** @param array<string,mixed> $options */
    public static function allowed(User $reader, array $options): bool
    {
        if (! $reader->isWholesaleStaff() || ! CrmAccess::canView($reader, 'reports_stall')) {
            return false;
        }
        foreach (['debts' => 'customers', 'shifts' => 'shifts', 'receipts' => 'receipts'] as $section => $feature) {
            if (in_array($section, $options['sections'], true) && ! CrmAccess::canView($reader, $feature)) {
                return false;
            }
        }

        return $options['stall_id'] ? CrmAccess::inScope($reader, $options['stall_id']) : CrmAccess::stallIds($reader) === null;
    }

    /** @return list<array{id:int,name:string}> */
    public static function choices(): array
    {
        return array_values(User::query()->where('role', UserRole::WholesaleStaff)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => CrmAccess::canView($u, 'reports_stall'))->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all());
    }

    /** @param array<string,mixed> $options
     * @return array<int,User> */
    public static function readers(array $options, bool $strict = false, bool $lock = false): array
    {
        $ids = $options['recipients'] ?? [];
        if (! $ids) {
            return [];
        }
        $people = User::query()->whereKey($ids)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->filter(fn (User $u) => self::allowed($u, $options))->keyBy('id')->all();
        if ($strict && count($people) !== count($ids)) {
            throw ValidationException::withMessages(['recipients' => 'Có người nhận thiếu quyền xem nội dung hoặc phạm vi vựa. Chọn lại người nhận hoặc thu hẹp báo cáo nhé.']);
        }

        return $people;
    }

    /** @return array<string,mixed> */
    public static function shared(User $reader, int $id): array
    {
        $item = MamSchedule::find($id);
        abort_unless(AssistantSchedule::enabled() && $item && $item->enabled && in_array($reader->id, $item->latest['delivered'] ?? [], true)
            && in_array($reader->id, $item->options['recipients'] ?? [], true) && self::allowed($reader, $item->options), 403);
        $owner = User::findOrFail($item->user_id);
        abort_unless($owner->isOwner() && $owner->is_active, 403);
        AssistantSchedule::scope($reader, $item->options['stall_id']);
        $latest = $item->latest;
        unset($latest['delivered']);

        return ['shared' => true, 'items' => [['id' => $id, 'label' => 'Bản tin được chia sẻ', 'scope' => $item->options['scope'], 'options' => ['sections' => $item->options['sections']],
            'latest' => $latest, 'enabled' => true, 'available' => true, 'checked' => $latest['as_of']]], 'sections' => AssistantSchedule::SECTIONS, 'running' => true, 'usage' => null];
    }

    /** @param list<int> $samples */
    public static function unusual(int $value, array $samples): ?float
    {
        if (count($samples) < 4) {
            return null;
        }
        $middle = (float) collect($samples)->median();
        if ($middle <= 0) {
            return null;
        }
        $mad = (float) collect($samples)->map(fn ($v) => abs($v - $middle))->median();

        return abs($value - $middle) >= max(0.25 * $middle, 4.4478 * $mad) ? $middle : null;
    }

    /** @param array<string,mixed> $options
     * @param array<string,mixed> $current
     * @return array{list<string>,list<string>} */
    public static function compare(User $owner, array $options, array $current, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $reports = app(StallReportService::class);
        $shifts = $reports->shifts($owner, $from->subWeeks(8), $to->subWeek(), $options['stall_id']);
        $series = [];
        $days = (int) $from->diffInDays($to) + 1;
        $daily = $reports->summarize($shifts)['by_day'];
        $open = $shifts->filter(fn (Shift $s) => $s->isOpen())->map(fn (Shift $s) => $s->work_date->toDateString())->all();
        for ($i = 1; $i <= 8; $i++) {
            $a = $from->subWeeks($i)->toDateString();
            $b = $to->subWeeks($i)->toDateString();
            $part = array_filter($daily, static fn ($d) => $d['date'] >= $a && $d['date'] <= $b && ! in_array($d['date'], $open, true));
            if (count($part) === $days) {
                $series[] = ['revenue' => array_sum(array_column($part, 'revenue')), 'orders_count' => array_sum(array_column($part, 'orders_count'))];
            }
        }
        $alerts = [];
        foreach (['revenue' => 'Doanh thu', 'orders_count' => 'Số đơn'] as $key => $title) {
            $median = self::unusual((int) $current[$key], array_column($series, $key));
            if ($median !== null) {
                $pct = ($current[$key] - $median) * 100 / $median;
                $alerts[] = $title.($pct < 0 ? ' thấp' : ' cao').' bất thường, lệch '.number_format(abs($pct), 1, ',', '.').'% so với trung vị '.number_format($median, 0, ',', '.').($key === 'revenue' ? ' đ' : ' đơn').'.';
            }
        }
        $n = count($series);

        return [[$n < 4 ? "Chỉ có $n kỳ đủ dữ liệu, cần ít nhất 4 kỳ để phát hiện bất thường." : "Đã so với $n kỳ cùng thứ trong 8 tuần trước."], $alerts];
    }
}
