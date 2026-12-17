<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Một danh mục dùng cho cả mô hình và bộ kiểm tra lời gọi tại CRM. */
final class ReportTools
{
    public const GROUPS = [
        'sales_summary' => 'summary',
        'sales_by_day' => 'day',
        'sales_by_stall' => 'stall',
        'sales_by_shift' => 'slot',
        'product_sales' => 'product',
        'customer_sales' => 'customer',
        'current_stock' => 'stock',
        'customer_debt' => 'debt',
    ];

    private const DESCRIPTIONS = [
        'sales_summary' => 'Tổng hợp doanh thu, số đơn, lợi nhuận vựa, tiền thu, nợ mới hoặc chi phí toàn kỳ.',
        'sales_by_day' => 'Diễn biến hoặc xếp hạng các ngày bán theo một chỉ số.',
        'sales_by_stall' => 'So sánh, xếp hạng hoặc liệt kê từng vựa, sạp.',
        'sales_by_shift' => 'Phân tích theo từng loại ca bán.',
        'product_sales' => 'Lượng hàng đã bán, các sản phẩm bán chạy, bán chậm, số đơn chứa từng sản phẩm, doanh thu hoặc lợi nhuận từng sản phẩm.',
        'customer_sales' => 'Khách mua hàng trong kỳ theo doanh thu, số đơn hoặc nợ phát sinh trong kỳ.',
        'current_stock' => 'Lượng còn trong kho ngay bây giờ. Không hỗ trợ tồn tại một thời điểm quá khứ.',
        'customer_debt' => 'Số dư nợ hiện tại của khách hàng. Không phải nợ phát sinh trong một kỳ hay nợ nhà cung cấp.',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function available(User $user, bool $afterProducts = false): array
    {
        $tools = [];
        $base = [
            'mode' => self::options(['new', 'refine'], 'new cho yêu cầu độc lập. refine chỉ khi tiếp tục bộ lọc trước.'),
            'stall' => self::text('Mã hoặc tên vựa nguyên văn nếu có. all để bỏ lọc vựa.'),
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Chỉ dùng khi có yêu cầu giới hạn số kết quả.'],
            'order' => self::options(['asc', 'desc'], 'asc thấp lên cao, desc cao xuống thấp.'),
        ];
        $period = [
            'period' => self::options(['today', 'yesterday', 'day_before_yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'last_days', 'range'], 'Tuần hiện tại từ thứ hai đến hôm nay. Dùng last_days với days cho N ngày gần nhất. Dùng range với from và to cho khoảng ngày cụ thể.'),
            'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 367],
            'from' => self::text('Ngày đầu kỳ YYYY-MM-DD, chỉ khi period=range.'),
            'to' => self::text('Ngày cuối kỳ YYYY-MM-DD, chỉ khi period=range. Một ngày thì from và to giống nhau.'),
            'slot' => self::options(['morning', 'night', 'full', 'all'], 'Sáng, tối, ca ngày hoặc mọi ca.'),
        ];
        foreach (self::GROUPS as $name => $group) {
            $permission = match ($group) {
                'stock' => 'stock', 'debt' => 'customers', default => 'reports_stall',
            };
            if (! CrmAccess::canView($user, $permission)) {
                continue;
            }
            $fields = $base;
            if ($group === 'summary') {
                unset($fields['order'], $fields['limit']);
            }
            if (! in_array($group, ['stock', 'debt'], true)) {
                $fields += $period;
                $metrics = match ($group) {
                    'product' => ['base_qty', 'orders_count', 'revenue', 'profit'],
                    'customer' => ['orders_count', 'revenue', 'new_debt'],
                    default => array_values(array_diff(array_keys(SalesReportQuestion::METRICS), ['base_qty'])),
                };
                $fields['metric'] = self::options($metrics, 'Chỉ số chính. Bỏ qua khi giữ chỉ số cũ.');
            }
            if (in_array($group, ['product', 'stock'], true)) {
                $fields['product'] = self::text('Tên đúng mặt hàng được nêu, không gồm đơn vị. all để bỏ lọc.');
                $fields['unit'] = self::text('Đơn vị gốc khi được yêu cầu, ví dụ kg, bó. all để bỏ lọc.');
                if ($afterProducts) {
                    $fields['previous_position'] = [
                        'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
                        'description' => 'Vị trí mặt hàng trong bảng sản phẩm vừa hiển thị, bắt đầu từ 1. Khi hỏi tiếp về mặt hàng đứng đầu, thứ hai… dùng mode=refine và vị trí thay cho product. Gửi unit nếu người dùng chỉ rõ nhóm đơn vị. Tồn kho giữ vựa và bỏ kỳ bán.',
                    ];
                }
            }
            if ($group === 'debt') {
                $fields['customer'] = self::text('Tên khách cụ thể như trong yêu cầu, all để bỏ lọc.');
            }
            $tools[$name] = self::definition($name, self::DESCRIPTIONS[$name], $fields, 'mode');
        }

        return $tools;
    }

    /** @param list<string> $values
     * @return array<string, mixed>
     */
    private static function options(array $values, string $description): array
    {
        return ['type' => 'string', 'enum' => $values, 'description' => $description];
    }

    /** @return array<string, mixed> */
    private static function text(string $description): array
    {
        return ['type' => 'string', 'description' => $description, 'minLength' => 1, 'maxLength' => 100];
    }

    /** @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function definition(string $name, string $description, array $fields, string $required): array
    {
        return ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $description,
            'parameters' => ['type' => 'object', 'properties' => $fields, 'required' => [$required], 'additionalProperties' => false],
        ]];
    }

    /** @param array<string, mixed> $tools
     * @param  array<string, mixed>  $arguments
     */
    public static function validate(array $tools, string $tool, array $arguments): void
    {
        if (! isset($tools[$tool])) {
            self::invalid('Tên công cụ không thuộc danh sách đã cung cấp.');
        }
        $schema = $tools[$tool]['function']['parameters'];
        $missing = array_diff($schema['required'], array_keys($arguments));
        if ($missing !== []) {
            self::invalid('Thiếu tham số '.implode(', ', $missing).'.');
        }
        foreach ($arguments as $key => $value) {
            $spec = $schema['properties'][$key] ?? null;
            if ($spec === null) {
                self::invalid('Công cụ '.$tool.' có tham số ngoài danh sách cho phép.');
            }
            if ($spec['type'] === 'integer') {
                if (! is_int($value) || $value < $spec['minimum'] || $value > $spec['maximum']) {
                    self::invalid('Tham số '.$key.' cần là số nguyên trong khoảng cho phép. Kiểu đã nhận là '.get_debug_type($value).'.');
                }
            } elseif (! is_string($value) || trim($value) === '' || mb_strlen($value) > 100
                || (isset($spec['enum']) && ! in_array($value, $spec['enum'], true))) {
                self::invalid('Tham số '.$key.' không đúng định dạng hoặc giá trị cho phép. Kiểu đã nhận là '.get_debug_type($value).'.');
            }
        }
    }

    /** @param 'period'|'metric' $reason */
    public static function clarify(string $reason): never
    {
        $question = $reason === 'period'
            ? 'Bạn muốn xem khoảng thời gian nào? Chọn một mốc bên dưới hoặc nhắn ngày cụ thể cho mình nhé.'
            : 'Mình nên tính theo lượng bán, số đơn, doanh thu hay chỉ số nào khác?';
        throw ValidationException::withMessages(['question' => $question, $reason => $question]);
    }

    public static function invalid(string $detail = 'Các bộ lọc không khớp với công cụ.'): never
    {
        throw ValidationException::withMessages([
            'question' => 'Mình chưa hiểu đủ để làm đúng yêu cầu. Bạn thử nói rõ việc cần làm hoặc chọn trong mục Công cụ nhé.',
            'tool' => $detail,
        ]);
    }
}
