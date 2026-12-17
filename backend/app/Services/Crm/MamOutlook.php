<?php

namespace App\Services\Crm;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\User;
use App\Support\MarketTime;
use App\Support\VietText;
use Carbon\CarbonImmutable;

final class MamOutlook
{
    public function __construct(private StallReportService $reports, private AssistantDataset $dataset) {}

    /** @param array<string,mixed> $calendar
     * @return array<string,mixed> */
    public static function tool(User $actor, array $calendar): array
    {
        $topics = ['revenue'];
        if (CrmAccess::canView($actor, 'cat_staff')) {
            $topics[] = 'staff';
        }
        if (CrmAccess::canView($actor, 'stock')) {
            $topics[] = 'stock';
        }

        return AssistantAgentTools::tool('crm_outlook', 'Hiệu suất nhân viên theo doanh thu thuần sau hàng trả trong kỳ period. Dự báo doanh thu hoặc tồn kho cho horizon dựa trên 28 ngày trước. Không dùng thay báo cáo thực tế.', [
            'topic' => ['type' => 'string', 'enum' => $topics],
            'horizon' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 31, 'description' => 'Số ngày tới, tính từ ngày mai.'],
            'window' => ['type' => 'string', 'enum' => ['tomorrow', 'next_days', 'next_week', 'next_month']],
            'product' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
            'rank' => ['type' => 'string', 'enum' => ['revenue', 'orders', 'average', 'returns']],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
        ] + array_intersect_key($calendar, array_flip(['stall', 'from', 'to', 'days', 'period', 'slot'])), ['topic']);
    }

    /** @param array<string,mixed> $args
     * @return array<string,mixed> */
    public function run(User $actor, array $args, AssistantConversation $conversation): array
    {
        abort_unless(AssistantAgentTools::copilot() && CrmAccess::canView($actor, 'reports_stall'), 403);
        $topic = $args['topic'];
        $staff = $topic === 'staff';
        $stock = $topic === 'stock';
        abort_if(($staff && ! CrmAccess::canView($actor, 'cat_staff')) || ($stock && ! CrmAccess::canView($actor, 'stock')), 403);
        $today = MarketTime::today();
        if (! $staff && array_intersect(['period', 'from', 'to', 'days', 'slot', 'rank'], array_keys($args))) {
            SalesReportQuestion::ask('Bạn muốn dự báo bao nhiêu ngày tới? Mình dùng số liệu đã chốt của 28 ngày gần nhất nhé.');
        }
        if (! $stock && isset($args['product'])) {
            SalesReportQuestion::ask('Mình có thể dự báo tồn theo mặt hàng hoặc doanh thu toàn vựa. Bạn muốn xem mục nào?');
        }
        $params = $staff ? $args + ['period' => 'this_month'] : ['period' => 'range', 'from' => $today->subDays(28)->toDateString(), 'to' => $today->subDay()->toDateString()] + $args;
        $q = SalesReportQuestion::fromTool($actor, 'sales_by_stall', ['mode' => 'new', 'metric' => 'revenue'] + array_intersect_key($params, array_flip(['period', 'from', 'to', 'days', 'slot', 'stall'])), []);
        $shifts = $this->reports->shifts($actor, $q->from, $q->to, $q->stallId, $q->slot);
        if ($shifts->count() > 5000) {
            SalesReportQuestion::ask('Kỳ này có hơn 5.000 ca. Bạn chọn riêng một vựa hoặc rút ngắn kỳ nhé.');
        }
        $open = $shifts->filter(fn (Shift $s) => $s->isOpen())->pluck('work_date')->map(fn ($d) => $d->toDateString())->all();
        $closed = $shifts->reject(fn (Shift $s) => in_array($s->work_date->toDateString(), $open, true));
        $history = $q->from->format('d/m/Y').' – '.$q->to->format('d/m/Y');
        $scope = $q->scope.' · '.$history;
        $source = route('crm.reports.stall-revenue', array_filter(['from' => $q->from->toDateString(), 'to' => $q->to->toDateString(), 'stall_id' => $q->stallId, 'slot' => $q->slot?->value]), false);
        $rows = $values = $columns = [];
        $total = 0;
        $money = static fn ($n) => number_format($n, 0, ',', '.').' đ';
        $limit = $args['limit'] ?? 50;
        if ($staff) {
            $title = 'Hiệu suất người bán';
            $ids = $shifts->modelKeys();
            $sales = Sale::query()->whereIn('shift_id', $ids)->groupBy('seller_id')->selectRaw('seller_id, COUNT(*) AS orders, SUM(total_amount) AS gross')->toBase()->get()->keyBy('seller_id');
            $returns = SaleReturn::query()->join('sales', 'sales.id', '=', 'sale_returns.sale_id')->whereIn('sale_returns.shift_id', $ids)->groupBy('sales.seller_id')->selectRaw('sales.seller_id, SUM(sale_returns.total_amount) AS refunds')->toBase()->get()->keyBy('seller_id');
            $keys = array_unique([...$sales->keys()->all(), ...$returns->keys()->all()]);
            $names = User::query()->whereKey($keys)->pluck('name', 'id');
            $labels = ['revenue' => ['Doanh thu thuần', 'money'], 'orders' => ['Số đơn', 'count'], 'average' => ['Trung bình đơn trước trả', 'money'], 'returns' => ['Giá trị hàng trả', 'money']];
            $rank = $args['rank'] ?? 'revenue';
            foreach ([$rank => $labels[$rank]] + $labels as $key => [$label,$format]) {
                $columns[] = compact('key', 'label', 'format');
            }
            foreach ($keys as $id) {
                $n = (int) ($sales->get($id)->orders ?? 0);
                $gross = (int) ($sales->get($id)->gross ?? 0);
                $refund = (int) ($returns->get($id)->refunds ?? 0);
                $values[] = ['label' => ($names[$id] ?? 'Người bán').' #'.$id, 'revenue' => $gross - $refund, 'orders' => $n, 'average' => $n ? (int) round($gross / $n) : null, 'returns' => $refund];
            }
            usort($values, static fn ($a, $b) => ($b[$rank] <=> $a[$rank]) ?: strcmp($a['label'], $b['label']));
            $total = count($values);
            $values = array_slice($values, 0, $limit);
            foreach ($values as $row) {
                $rows[] = [$row['label'], $row['orders'].' đơn · '.$money($row['revenue']).' sau trả · Hàng trả '.$money($row['returns'])];
            }
            $message = $values ? ($values[0]['label'].' đứng đầu theo '.mb_strtolower($labels[$rank][0]).'.') : 'Mình chưa thấy giao dịch trong kỳ.';
            $method = 'Hàng trả trừ cho người bán đơn gốc vào ngày trả. Trung bình đơn tính trước khi trả.'.($open ? ' Có ca còn mở, số liệu tạm tính.' : '');
            if ($q->slot) {
                $scope .= ' · '.$q->slot->value;
            }
        } else {
            $start = match ($args['window'] ?? 'next_days') {
                'next_week' => $today->startOfWeek(CarbonImmutable::MONDAY)->addWeek(),
                'next_month' => $today->startOfMonth()->addMonth(),
                default => $today->addDay(),
            };
            $days = match ($args['window'] ?? 'next_days') {
                'tomorrow' => 1,'next_week' => 7,'next_month' => $start->daysInMonth,default => $args['horizon'] ?? 7,
            };
            $end = $start->addDays($days - 1);
            $count = $closed->pluck('work_date')->map(fn ($d) => $d->toDateString())->unique()->count();
            $title = $stock ? 'Ước tính tồn cuối kỳ' : 'Dự báo doanh thu';
            $scope = $q->scope.' · '.$start->format('d/m/Y').' – '.$end->format('d/m/Y');
            $method = 'Mẫu '.$count.' ngày có ca đã chốt từ '.$history.'. Bỏ ngày có ca mở và ngày thiếu dữ liệu.';
            if ($count < 7) {
                $message = 'Mình mới có '.$count.' ngày đủ dữ liệu, cần ít nhất 7 ngày trong 28 ngày gần đây để ước tính.';
            } elseif ($stock) {
                $stockRows = $this->dataset->stock($actor, $q);
                $lead = (int) $today->diffInDays($end);
                foreach ($this->reports->byProduct($closed->modelKeys()) as $product) {
                    $p = $product['product_id'];
                    if ($product['base_qty'] <= 0 || (isset($args['product']) && ! str_contains(VietText::fold($product['product_name']), VietText::fold($args['product'])))) {
                        continue;
                    }
                    $qty = $stockRows[$p]['stock_qty'] ?? 0;
                    $rate = $product['base_qty'] / $count;
                    $values[] = ['label' => $product['product_name'], 'unit' => $product['base_unit'], 'stock' => $qty, 'daily' => round($rate, 3), 'days' => round($qty / $rate, 1), 'left' => round(max(0, $qty - $rate * $lead), 3), 'gap' => round(max(0, $rate * $lead - $qty), 3)];
                }
                usort($values, static fn ($a, $b) => $a['days'] <=> $b['days']);
                $total = count($values);
                $need = count(array_filter($values, fn ($row) => $row['gap'] > 0));
                $values = array_slice($values, 0, $limit);
                foreach ($values as $row) {
                    $rows[] = [$row['label'], $row['days'].' ngày đủ bán · Còn '.$row['left'].' '.$row['unit'].' cuối kỳ · Cần thêm '.$row['gap'].' '.$row['unit']];
                }
                $message = $total ? "Dự kiến $need trong $total mặt hàng có lượng bán dương sẽ thiếu trước cuối kỳ." : 'Mình chưa thấy mặt hàng có lượng bán dương để dự báo.';
                $method .= ' Giả định giữ tốc độ bán bình quân, không nhập thêm. Tính từ tồn hiện tại đến hết ngày cuối dự báo.';
                foreach (['gap' => 'Cần nhập', 'left' => 'Tồn dự kiến', 'stock' => 'Tồn hiện tại', 'daily' => 'Bán mỗi ngày', 'days' => 'Số ngày đủ bán'] as $key => $label) {
                    $columns[] = ['key' => $key, 'label' => $label, 'format' => $key === 'days' ? 'days' : 'quantity'];
                }
            } else {
                $daily = $this->reports->summarize($closed)['by_day'];
                $series = array_column($daily, 'revenue', 'date');
                $estimates = self::forecast($series, $start, $days);
                $columns = [['key' => 'estimate', 'label' => 'Doanh thu ước tính', 'format' => 'money']];
                foreach ($estimates as $day => $v) {
                    $values[] = ['label' => $day, 'estimate' => $v];
                    $rows[] = [$day, $money($v)];
                }
                $message = 'Mình ước tính doanh thu '.$days.' ngày khoảng '.$money(array_sum($estimates)).'.';
                $method .= ' Trung bình cùng thứ nếu có ít nhất hai mẫu, còn lại dùng trung bình chung. Chưa tính ngày lễ và thay đổi giá.';
            }
        }
        $rows[] = ['Cách tính', $method];

        return ['kind' => 'lookup', 'resource' => 'crm_outlook', 'title' => $title, 'scope' => $scope, 'message' => $message, 'source' => $source, 'rows' => $rows, 'values' => $values, 'columns' => $columns, 'total_groups' => $total ?: count($values), 'calendar' => $topic === 'revenue', 'warnings' => [$method], 'context' => $conversation->reportContext([])];
    }

    /** @param array<string,int> $history
     * @return array<string,int> */
    public static function forecast(array $history, CarbonImmutable $start, int $days): array
    {
        if (count($history) < 7 || $days < 1 || $days > 31) {
            return [];
        }
        $samples = $result = [];
        foreach ($history as $date => $amount) {
            $samples[CarbonImmutable::parse($date)->isoWeekday()][] = $amount;
        }
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i);
            $set = $samples[$date->isoWeekday()] ?? [];
            if (count($set) < 2) {
                $set = $history;
            }
            $result[$date->toDateString()] = (int) round(array_sum($set) / count($set));
        }

        return $result;
    }
}
