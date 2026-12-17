<?php

namespace App\Services\Crm\Analytics;

use App\Enums\ReceiptStatus;
use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\CrmAccess;

/** Từ điển nghiệp vụ dùng chung cho schema gửi AI và bộ kiểm tra trước khi đọc. */
final class DatasetRegistry
{
    public const DIMENSIONS = [
        'stall' => 'Vựa', 'day' => 'Ngày', 'month' => 'Tháng', 'slot' => 'Loại ca',
        'state' => 'Trạng thái', 'shift' => 'Ca', 'customer' => 'Khách',
        'supplier' => 'Nhà vườn', 'product' => 'Mặt hàng', 'unit' => 'Đơn vị',
    ];

    /** @return array<string,array{title:string,permission:string,metrics:list<string>,dimensions:list<string>,states:list<string>}> */
    public static function available(User $user): array
    {
        $calendar = ['stall', 'day', 'month'];
        $sets = [
            'shifts' => ['Ca bán', 'shifts', ['shift_count', 'stall_count', 'due_amount', ...MetricRegistry::SALES],
                [...$calendar, 'slot', 'state', 'shift'], ['open', 'closed', 'pending', 'confirmed', 'due']],
            'sales' => ['Bán hàng', 'reports_stall', [...MetricRegistry::SALES, 'stall_count'], [...$calendar, 'slot'], []],
            'receipts' => ['Phiếu nhập', 'receipts', ['receipt_count', 'short_count', 'stall_count'], [...$calendar, 'state', 'supplier', 'product'], array_column(ReceiptStatus::cases(), 'value')],
            'customers' => ['Công nợ khách', 'customers', ['customer_count', 'debt_balance', 'stall_count'], ['stall', 'customer'], []],
            'stock' => ['Tồn hiện tại', 'stock', ['product_count', 'lot_count', 'stock_qty', 'stall_count'], ['stall', 'product', 'supplier', 'unit'], []],
        ];
        $available = [];
        foreach ($sets as $key => [$title, $permission, $metrics, $dimensions, $states]) {
            if (CrmAccess::canView($user, $permission) && CrmAccess::canView($user, 'reports_stall')) {
                $available[$key] = compact('title', 'permission', 'metrics', 'dimensions', 'states');
            }
        }

        return $available;
    }

    /**
     * @param  array<string,array<string,mixed>>  $calendar
     * @return array<string,mixed>
     */
    public static function tool(User $user, array $calendar): array
    {
        $sets = self::available($user);
        $names = static function (string $key) use ($sets): array {
            $names = [];
            foreach ($sets as $set) {
                if (is_array($set[$key])) {
                    array_push($names, ...$set[$key]);
                }
            }

            return array_values(array_unique($names));
        };
        $choice = static fn (array $values) => ['type' => 'string', 'enum' => $values];
        $list = static fn (array $spec, int $max) => ['type' => 'array', 'items' => $spec, 'maxItems' => $max];
        $fields = array_intersect_key($calendar, array_flip(['mode', 'period', 'from', 'to', 'days', 'slot', 'stall', 'order']));
        if (isset($sets['stock'])) {
            $fields['unit'] = ['type' => 'string', 'minLength' => 1, 'maxLength' => 50,
                'description' => 'Chỉ áp dụng cho stock. Đơn vị gốc như kg, bó. Dùng all để bỏ lọc đơn vị.'];
        }
        $threshold = [
            'type' => 'object', 'required' => ['field', 'op', 'value'], 'additionalProperties' => false,
            'properties' => [
                'field' => $choice($names('metrics')), 'op' => $choice(['eq', 'gt', 'gte', 'lt', 'lte']),
                'value' => ['type' => 'number', 'minimum' => -999999999999999, 'maximum' => 999999999999999],
            ],
        ];
        $dictionary = [];
        foreach ($sets as $name => $set) {
            $dictionary[] = $name.' ('.$set['title'].') '.implode(',', array_diff($set['metrics'], MetricRegistry::SALES))
                .(in_array('revenue', $set['metrics'], true) ? ' và các chỉ số bán hàng trừ base_qty' : '')
                .' nhóm theo '.implode(',', $set['dimensions']);
        }

        return AssistantAgentTools::tool('query_analytics',
            'Ghép chỉ số và tối đa 3 chiều, đếm, lọc và xếp hạng. '.implode('. ', $dictionary)
            .'. Ca chưa có đơn dùng state=open và filters orders_count eq 0. due_amount chỉ với pending. short_count là số phiếu từng nhận thiếu, khác trạng thái short. Không đặt kỳ cho tồn, dư nợ. Câu mới cần dataset, metrics. Hỏi tiếp dùng refine.',
            $fields + [
                'dataset' => $choice(array_keys($sets)),
                'metrics' => $list($choice($names('metrics')), 5) + ['minItems' => 1],
                'dimensions' => $list($choice($names('dimensions')), 3) + ['description' => 'Bỏ trống để tính tổng.'],
                'state' => $choice(['all', ...$names('states')]),
                'filters' => $list($threshold, 4) + ['description' => 'Lọc từng ca, khách, phiếu, lô trước khi nhóm.'],
                'having' => $list($threshold, 4) + ['description' => 'Điều kiện trên chỉ số sau khi nhóm.'],
                'sort_by' => $choice($names('metrics')), 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'use_page' => ['type' => 'boolean', 'description' => 'Chỉ dùng khi hỏi theo bộ lọc trên màn hình danh sách.'],
                'all_dates' => ['type' => 'boolean', 'description' => 'Bỏ kỳ cũ khi hỏi tiếp.'],
            ], ['mode']);
    }
}
