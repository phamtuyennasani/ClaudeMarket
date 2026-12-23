<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Các kỳ sử dụng ngày bán đã qua. Việc chờ và công nợ là ảnh chụp tại lần kiểm tra. */
final class MamDigest
{
    public function __construct(private StallReportService $reports, private TodoService $todo) {}

    /** @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function make(User $user, array $options, CarbonImmutable $now): array
    {
        AssistantTools::authorize($user, 'mam_schedule');
        $id = $options['stall_id'];
        $scope = AssistantSchedule::scope($user, $id);
        $days = $options['frequency'] === 'daily' ? 1 : 7;
        $to = $now->startOfDay()->subDay();
        $from = $to->subDays($days - 1);
        $period = $from->format('d/m/Y').($days > 1 ? ' – '.$to->format('d/m/Y') : '');
        $selected = $options['sections'];
        $has = static fn ($key) => in_array($key, $selected, true);
        $lines = $alerts = [];
        $money = static fn (int $v) => number_format($v, 0, ',', '.').' đ';
        $visible = static fn (Builder $query): Builder => $id ? $query->where('stall_id', $id) : $query;
        if ($has('sales') || $has('expenses')) {
            $shifts = $this->reports->shifts($user, $from, $to, $id);
            $stats = $this->reports->summarize($shifts, $from, $to)['totals'];
            $revenue = (int) $stats['revenue'];
            $open = $shifts->filter(static fn (Shift $s) => $s->isOpen())->count();
            if ($has('sales')) {
                $before = $this->reports->shifts($user, $from->subDays($days), $to->subDays($days), $id);
                $previous = (int) $this->reports->summarize($before)['totals']['revenue'];
                $lines[] = $stats['orders_count'].' đơn · Doanh thu '.$money($revenue).' · Đã thu '.$money((int) $stats['collected']).'.';
                if ($previous > 0 && $shifts->isNotEmpty() && ! $open && ! $before->contains(static fn (Shift $s) => $s->isOpen())) {
                    $drop = ($previous - $revenue) * 100 / $previous;
                    $comparison = 'Doanh thu '.($drop > 0 ? 'giảm ' : ($drop < 0 ? 'tăng ' : 'không đổi')).($drop == 0 ? '' : number_format(abs($drop), 1, ',', '.').'%').' so với '.($days === 1 ? 'ngày' : '7 ngày').' liền trước.';
                    if ($drop >= $options['drop']) {
                        $alerts[] = $comparison;
                    } else {
                        $lines[] = $comparison;
                    }
                } else {
                    $lines[] = 'Chưa đủ hai kỳ đã chốt có doanh thu kỳ gốc để so sánh.';
                }
            }
            if ($has('sales') && ($options['history'] ?? false)) {
                if ($open || $shifts->pluck('work_date')->unique()->count() !== $days) {
                    $lines[] = 'Kỳ này chưa đủ ngày đã chốt để kiểm tra bất thường.';
                } else {
                    [$context,$signals] = MamWatch::compare($user, $options, $stats, $from, $to);
                    array_push($lines, ...$context);
                    array_push($alerts, ...$signals);
                    if ($signals) {
                        $lines[] = 'Gợi ý · Hãy đối chiếu theo vựa, hàng trả và sản phẩm bán chạy trước khi điều chỉnh nhập hàng.';
                    }
                }
            }
            if ($has('expenses')) {
                $cost = (int) $stats['expenses_total'];
                $lines[] = 'Chi trong ca '.$money($cost).' · Thực thu sau chi '.$money((int) $stats['net_collected']).'.';
                if ($cost > 0 && ($revenue <= 0 || $cost * 100 >= $options['expense'] * $revenue)) {
                    $alerts[] = $revenue > 0 ? 'Chi phí bằng '.number_format($cost * 100 / $revenue, 1, ',', '.').'% doanh thu.' : 'Có chi phí nhưng doanh thu chưa dương.';
                }
                $loss = $shifts->filter(static fn (Shift $shift) => (int) $shift->shrink_qty > 0)->count();
                if ($loss) {
                    $alerts[] = $loss.' ca có hao hụt cần đối chiếu.';
                }
            }
            if ($open) {
                $lines[] = $open.' ca trong kỳ còn mở, số liệu tạm tính.';
            }
        }
        if ($has('debts')) {
            $customers = $visible(CrmAccess::scope(Customer::query(), $user))->where('debt_balance', '>', 0);
            $lines[] = 'Hiện có '.(clone $customers)->count().' khách còn nợ '.$money((int) (clone $customers)->sum('debt_balance')).'.';
            $high = (clone $customers)->where('debt_balance', '>=', $options['debt'])->count();
            if ($high) {
                $alerts[] = $high.' khách nợ từ '.$money($options['debt']).'.';
            }
            $reversed = $visible(CrmAccess::scope(DebtCollection::query(), $user))->where('reversed_at', '>=', $from->utc())
                ->where('reversed_at', '<', $to->addDay()->utc())->count();
            if ($reversed) {
                $alerts[] = $reversed.' lần đảo thu nợ trong kỳ.';
            }
        }
        if ($has('shifts')) {
            $current = $visible(CrmAccess::scope(Shift::query(), $user))->where('status', 'open')->count();
            $pending = $visible($this->todo->unconfirmedShifts($user))->count();
            $due = $visible($this->todo->dueShifts('close_alert_time', $user))->count();
            $lines[] = 'Hiện có '.$current.' ca đang mở và '.$pending.' ca chờ xác nhận.';
            if ($due) {
                $alerts[] = $due.' ca đã đến hạn chốt.';
            }
        }
        if ($has('receipts')) {
            $waiting = $visible($this->todo->receiptQuery('waiting', $user))->count();
            $short = $visible($this->todo->receiptQuery('short', $user))->count();
            $over = $visible($this->todo->receiptQuery('over', $user))->count();
            $prices = $visible($this->todo->receiptQuery('bao_overdue', $user))->count();
            $lines[] = 'Hiện có '.$waiting.' phiếu chờ nhận.';
            if ($short) {
                $alerts[] = $short.' phiếu nhận thiếu chờ xác nhận.';
            }
            if ($over) {
                $alerts[] = $over.' phiếu nhận dư hàng chờ lập phiếu cho phần dư.';
            }
            if ($prices) {
                $alerts[] = $prices.' phiếu quá hạn báo giá cho lái.';
            }
        }
        $filters = array_filter(['stall_id' => $id]);
        if ($alerts && ! array_filter($lines, static fn ($s) => str_starts_with($s, 'Gợi ý'))) {
            $lines[] = 'Gợi ý · '.match (true) {
                $has('receipts') && ($short || $prices) => 'Đối chiếu phiếu thiếu và giá báo với vựa.',
                $has('shifts') && $due => 'Kiểm tra tồn và tiền bàn giao trước khi chốt ca.',
                $has('debts') && ($high || $reversed) => 'Đối chiếu sổ nợ và các lần thu trước khi nhắc khách.',
                default => 'Kiểm tra chi phí theo ca và các đơn trả hàng.',
            };
        }
        $source = match (true) {
            $has('sales') || $has('expenses') => route('crm.reports.stall-revenue', $filters + ['from' => $from->toDateString(), 'to' => $to->toDateString()], false),
            $has('debts') => route('crm.customers.index', $filters + ['owing' => 1, 'include_inactive' => 1], false),
            $has('shifts') => route('crm.shifts.index', $filters, false),
            default => route('crm.receipts.index', $filters, false),
        };

        return ['title' => $scope.' · '.$period, 'as_of' => $now->format('H:i d/m/Y'), 'lines' => $lines, 'alerts' => $alerts, 'source' => $source];
    }
}
