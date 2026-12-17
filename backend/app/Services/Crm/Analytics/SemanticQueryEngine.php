<?php

namespace App\Services\Crm\Analytics;

use App\Enums\ReceiptStatus;
use App\Enums\ShiftSlot;
use App\Models\User;
use App\Services\Crm\AssistantBrief;
use App\Services\Crm\AssistantConversation;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;

final class SemanticQueryEngine
{
    public function __construct(private readonly BusinessRows $source) {}

    /** @param array<string,mixed> $args
     * @param  array<string,mixed>  $page
     * @return array<string,mixed>
     */
    public function answer(User $user, array $args, AssistantConversation $conversation, array $page, ?AssistantBrief $brief): array
    {
        $plan = QueryPlan::make($user, $args, $conversation->filters, $page);
        $args = $plan->args;
        $groups = $distinct = [];
        $provisional = false;
        $units = [];
        $unit = isset($args['unit']) ? VietText::fold($args['unit']) : null;
        foreach ($this->source->read($user, $plan) as $row) {
            if ($unit !== null && VietText::fold($row['unit']) !== $unit) {
                continue;
            }
            if (isset($row['unit'])) {
                $units[$row['unit']] = true;
            }
            if (! self::passes($row, $args['filters'] ?? [])) {
                continue;
            }
            $keys = $parts = [];
            foreach ($plan->dimensions as $dimension) {
                $keys[] = $row['keys'][$dimension] ?? $row[$dimension];
                $parts[] = $row[$dimension];
            }
            $id = json_encode($keys, JSON_THROW_ON_ERROR);
            $groups[$id] ??= [
                'label' => implode(' · ', $parts) ?: 'Tổng cộng', 'unit' => $row['unit'] ?? '',
                'link' => array_intersect(['customer', 'shift'], $plan->dimensions) ? $row['link'] : null,
                'values' => array_fill_keys($plan->metrics, 0),
            ];
            $provisional = $provisional || ! empty($row['provisional']);
            foreach ($plan->metrics as $metric) {
                $key = MetricRegistry::DISTINCT[$metric] ?? null;
                if ($key !== null) {
                    $entity = $row['keys'][$key] ?? null;
                    if ($entity === null || isset($distinct[$id][$metric][$entity])) {
                        continue;
                    }
                    $distinct[$id][$metric][$entity] = true;
                }
                if (! isset($row[$metric])) {
                    $groups[$id]['values'][$metric] = null;
                } elseif (isset($groups[$id]['values'][$metric])) {
                    $groups[$id]['values'][$metric] += $row[$metric];
                }
            }
        }
        if (! $groups && ! $plan->dimensions) {
            $groups[] = ['label' => 'Tổng cộng', 'unit' => '', 'link' => null, 'values' => array_fill_keys($plan->metrics, 0)];
        }
        $all = array_values(array_filter($groups, static fn ($r) => self::passes($r['values'], $args['having'] ?? [])));
        $sort = $args['sort_by'] ?? $plan->metrics[0];
        if ((in_array('stock_qty', array_column($args['having'] ?? [], 'field'), true)
                || in_array('stock_qty', array_column($args['filters'] ?? [], 'field'), true) || $sort === 'stock_qty')
            && count($units) > 1) {
            if (isset($args['limit']) || isset($args['order']) || ! empty($args['filters']) || ! empty($args['having'])) {
                $examples = implode(', ', array_slice(array_keys($units), 0, 5));

                return [
                    'kind' => 'chat',
                    'message' => 'Hàng trong kho có nhiều đơn vị tính ('.$examples.'). Bạn muốn mình lọc theo đơn vị nào?',
                    'context' => $conversation->reportContext(['analytics' => $args, 'needs_unit' => true]),
                ];
            }
        }
        $ascending = ($args['order'] ?? 'desc') === 'asc';
        usort($all, static function ($a, $b) use ($sort, $ascending) {
            if ($sort === 'stock_qty' && $a['unit'] !== $b['unit']) {
                return $a['unit'] <=> $b['unit'];
            }
            $x = $a['values'][$sort];
            $y = $b['values'][$sort];
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null);
            }

            return ($ascending ? $x <=> $y : $y <=> $x) ?: $a['label'] <=> $b['label'];
        });
        $shown = array_slice($all, 0, $args['limit'] ?? 20);
        $rows = $facts = [];
        foreach ($shown as $item) {
            $cells = [];
            foreach ($item['values'] as $metric => $value) {
                $cells[] = MetricRegistry::line($metric, $value, $item['unit']);
            }
            $rows[] = [$item['label'], implode("\n", $cells), $item['link']];
            $fact = $item['values'];
            if (isset($fact['stock_qty'])) {
                $fact['stock_qty'] = Qty::num((int) $fact['stock_qty']);
                $fact['unit'] = $item['unit'];
            }
            $facts[] = ['label' => $item['label']] + $fact;
        }
        $title = DatasetRegistry::available($user)[$plan->dataset]['title'];
        if ($plan->dimensions) {
            $title .= ' theo '.mb_strtolower(implode(', ', array_map(static fn ($d) => DatasetRegistry::DIMENSIONS[$d], $plan->dimensions)));
        }
        $state = $args['state'] ?? 'all';
        $scope = [
            isset($args['unit']) ? 'Đơn vị '.$args['unit'] : null,
            $plan->stallId ? $args['stall'] : null, ShiftSlot::tryFrom($args['slot'] ?? '')?->label(),
            match ($state) {
                'open' => 'Đang mở','closed' => 'Đã chốt','pending' => 'Chờ xác nhận','confirmed' => 'Đã xác nhận','due' => 'Đến hạn chưa chốt',
                default => ReceiptStatus::tryFrom($state)?->crmLabel(),
            },
            $plan->from ? implode('/', array_reverse(explode('-', $plan->from))).($plan->from !== $plan->to ? ' – '.implode('/', array_reverse(explode('-', (string) $plan->to))) : '') : null,
        ];
        foreach (['filters', 'having'] as $type) {
            foreach ($args[$type] ?? [] as $condition) {
                $op = ['gte' => '≥', 'gt' => '>', 'lt' => '<', 'lte' => '≤', 'eq' => '='][$condition['op']];
                $scope[] = $condition['field'] === 'orders_count' && $op === '=' && $condition['value'] == 0
                    ? 'Chưa có đơn' : ($type === 'having' ? 'Theo nhóm · ' : '').MetricRegistry::LABELS[$condition['field']].' '.$op.' '.rtrim(rtrim(number_format($condition['value'], 3, ',', '.'), '0'), ',');
            }
        }
        $money = array_intersect($plan->metrics, MetricRegistry::SALES);
        if ($provisional && $money) {
            $scope[] = 'Có ca đang mở, số liệu còn thay đổi';
        }
        if ($plan->dataset === 'receipts' && array_intersect($plan->dimensions, ['supplier', 'product'])) {
            $scope[] = 'Mỗi phiếu tính một lần trong từng nhóm, theo các dòng hàng còn trên phiếu';
        }
        $message = ! $rows ? 'Mình không tìm thấy nhóm nào khớp điều kiện.' : ($plan->dimensions ? $title : str_replace("\n", ' · ', $rows[0][1]).'.');
        if (count($facts) === 1 && $plan->metrics === ['stock_qty']) {
            $item = $shown[0];
            $subject = $plan->dimensions === ['unit'] ? 'Kho' : $item['label'];
            $qty = MetricRegistry::format('stock_qty', $item['values']['stock_qty'], $item['unit']);
            $message = $subject.' hiện còn '.$qty.'.';
        }
        if ($plan->metrics === ['shift_count']) {
            $status = match ($state) {
                'open' => ' đang mở', 'pending' => ' chờ xác nhận', 'closed' => ' đã chốt',
                'due' => ' đến hạn chưa chốt', 'confirmed' => ' đã xác nhận', default => '',
            };
            if (! $rows) {
                $message = 'Không có ca nào'.$status.' khớp điều kiện bạn chọn.';
            } elseif (! $plan->dimensions || (count($all) === 1 && $plan->dimensions === ['stall'])) {
                $prefix = $plan->dimensions ? 'Vựa '.$shown[0]['label'].' có ' : 'Có ';
                $count = $shown[0]['values']['shift_count'];
                $message = ($count ? $prefix.$count.' ca' : 'Không có ca nào').$status.(in_array('Chưa có đơn', $scope, true) ? ' chưa có đơn' : '').'.';
            }
        }
        if (! $plan->dimensions) {
            $rows = [];
        } elseif (count($facts) > 1) {
            $brief?->analytics($plan, $facts, count($all));
        }
        $route = match ($plan->dataset) {
            'sales' => 'reports.stall-revenue', 'stock' => 'stock.index',
            default => $plan->dataset.'.index',
        };

        return [
            'kind' => 'lookup', 'resource' => 'query_analytics', 'title' => $title, 'open' => false,
            'source' => route('crm.'.$route, array_filter(['stall_id' => $plan->stallId, 'from' => $plan->from, 'to' => $plan->to,
                'slot' => ($args['slot'] ?? 'all') === 'all' ? null : $args['slot'],
                'status' => $state === 'all' ? null : ($state === 'due' ? 'open' : $state)]), false),
            'message' => $message, 'scope' => implode(' · ', array_filter($scope)),
            'as_of' => MarketTime::now()->format('H:i d/m/Y'), 'rows' => $rows,
            'total_groups' => $plan->dimensions ? count($all) : 0, 'dimensions' => $plan->dimensions, 'metrics' => $plan->metrics, 'values' => $facts,
            'context' => $conversation->reportContext(['analytics' => $args]),
        ];
    }

    /** @param array<string,mixed> $values
     * @param  list<array{field:string,op:string,value:int|float}>  $conditions
     */
    private static function passes(array $values, array $conditions): bool
    {
        foreach ($conditions as $condition) {
            if (! MetricRegistry::matches($values, $condition['field'], $condition['op'], $condition['value'])) {
                return false;
            }
        }

        return true;
    }
}
