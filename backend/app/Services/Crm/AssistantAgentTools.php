<?php

namespace App\Services\Crm;

use App\Ai\Skills\SkillRegistry;
use App\Models\User;
use App\Services\Crm\Analytics\DatasetRegistry;

/** AI chỉ chọn tham số nghiệp vụ. Không có trường nhận biểu thức SQL. */
final class AssistantAgentTools
{
    public const MAX_READS = 4;

    public static function enabled(): bool
    {
        return config('market.report_assistant') && config('market.mam_v2') && config('market.mam_v21');
    }

    public static function copilot(): bool
    {
        return self::enabled() && config('market.mam_v4');
    }

    public static function readable(string $name): bool
    {
        return isset(ReportTools::GROUPS[$name]) || in_array($name, ['crm_lookup', 'crm_analyze', 'query_analytics', 'current_record'], true);
    }

    /** Công cụ AI được gọi ở lượt đọc kết quả: mọi công cụ đọc, thêm dự báo. Dự báo không nằm trong crm_read_plan. */
    public static function reads(string $name): bool
    {
        return self::readable($name) || ($name === 'crm_outlook' && self::copilot());
    }

    /**
     * @param  array<string,array<string,mixed>>  $tools
     * @param  array<string,mixed>  $previous
     * @return array<string,array<string,mixed>>
     */
    public static function extend(User $user, array $tools, array $previous, bool $record = false): array
    {
        if (! config('market.mam_v2')) {
            return $tools;
        }

        $tools['crm_analyze'] = self::analysis($user, $tools);
        if (self::enabled() && $user->isOwner()) {
            $tools['crm_analyze']['function']['parameters']['properties']['use_rules'] = [
                'type' => 'array', 'items' => self::choice(['low_stock_days', 'restock_days', 'debt_limit']), 'minItems' => 1, 'maxItems' => 3,
                'description' => 'Khi yêu cầu dùng quy tắc đã nhớ, CRM áp dụng ngưỡng hàng sắp hết, số ngày nhập đủ hoặc ngưỡng nợ cao. Bỏ ngưỡng người dùng chưa cho.',
            ];
        }
        if (self::copilot()) {
            if ($record) {
                $tools['current_record'] = self::tool('current_record',
                    'Tra chính xác chi tiết đang mở hoặc đã xem ở lượt trước. Khách có dư nợ, lần thu gần nhất, sổ nợ. Ca có trạng thái và số liệu. Phiếu có từng dòng.',
                    ['target' => self::choice(['page', 'previous'])], []);
            }
            $tools['query_analytics'] = DatasetRegistry::tool($user, $tools['sales_by_stall']['function']['parameters']['properties']);
            $tools['crm_lookup']['function']['parameters']['properties']['mode'] = self::choice(['new', 'refine'])
                + ['description' => 'Dùng refine khi lọc tiếp danh sách trước. Bỏ khi tra mới.'];
        }
        // Một số cổng tương thích chỉ trả được một tool_call. Kiểm tra lại từng bước theo đúng schema gốc.
        $names = [];
        $fields = [];
        foreach ($tools as $name => $tool) {
            if (! self::readable($name)) {
                continue;
            }
            $names[] = $name;
            $fields += $tool['function']['parameters']['properties'];
        }
        if (isset($tools['query_analytics'])) {
            $extra = $tools['query_analytics']['function']['parameters']['properties']['metrics']['items']['enum'];
            $fields['metrics']['items'] = self::choice(array_values(array_unique([...$fields['metrics']['items']['enum'], ...$extra])));
        }
        $fields['metric'] = self::choice(array_keys(SalesReportQuestion::METRICS));
        $fields['tool'] = self::choice($names);
        $tools['crm_read_plan'] = self::tool('crm_read_plan',
            'Thực hiện từ 2 đến 4 truy vấn khác nhau trong một lượt. Mỗi bước gồm tool và tham số trực tiếp như khi gọi tool đó. mode=new cho câu độc lập. Dùng crm_analyze khi cần ghép dữ liệu theo từng dòng.',
            ['steps' => ['type' => 'array', 'minItems' => 2, 'maxItems' => self::MAX_READS, 'items' => self::object($fields, ['tool'])]],
            ['steps']);
        if (($previous['analysis']['group'] ?? $previous['group'] ?? '') === 'product' && CrmAccess::canView($user, 'stock') && CrmAccess::canAct($user, 'receipts')) {
            $tools['restock_draft'] = self::tool('restock_draft',
                'Soạn phiếu nhập cho các sản phẩm trong phân tích vừa xem. CRM đọc lại tồn và tính lượng cần nhập. Chỉ dùng khi người dùng yêu cầu lập phiếu. Hỏi lại số ngày nếu chưa rõ.',
                ['target_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90]], ['target_days']);
        }

        if (self::enabled()) {
            $fields = array_intersect_key($tools['crm_analyze']['function']['parameters']['properties'], array_flip([
                'mode', 'period', 'days', 'from', 'to', 'compare', 'compare_from', 'compare_to', 'slot', 'stall',
                'product', 'unit', 'customer',
            ]));
            $fields['metric'] = self::choice(array_keys(SalesReportQuestion::METRICS));
            $fields['direction'] = self::choice(['down', 'up', 'auto']);
            $fields['targets'] = [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 8,
                'items' => self::choice(array_keys(AssistantInvestigation::TARGETS)),
                'description' => 'Chỉ những góc nhìn người dùng yêu cầu đích danh. Bỏ khi cần tự khám phá.',
            ];
            $tools['crm_investigate'] = self::tool('crm_investigate',
                'Dùng riêng khi cần tìm nguyên nhân, chẩn đoán biến động hay giải thích vì sao. CRM sẽ lần lượt so sánh, xem kết quả rồi điều tra sâu hơn. Nêu metric, kỳ, chiều biến động nếu biết. Mặc định so với kỳ liền trước bằng số ngày.', $fields, ['mode']);
            if ($user->isOwner()) {
                $tools['crm_memory'] = self::tool('crm_memory',
                    'Quản lý quy tắc nghiệp vụ lâu dài của chủ CRM. remember và forget chỉ đề xuất để xem trước. recall để xem lại. run để chạy lại báo cáo có tên bằng dữ liệu mới.',
                    [
                        'action' => self::choice(['remember', 'forget', 'recall', 'run']),
                        'key' => self::choice(array_keys(AssistantBusinessMemory::LABELS)),
                        'name' => ['type' => 'string', 'maxLength' => 80, 'minLength' => 1, 'description' => 'Tên gọi ngắn, dùng cho ghi chú note hoặc báo cáo report.'],
                        'value' => ['type' => 'string', 'maxLength' => 500, 'minLength' => 1, 'description' => 'Nội dung ghi chú, mã vựa hoặc số nguyên dạng chuỗi. Đổi triệu thành đồng. report dùng bảng vừa xem, bỏ value.'],
                    ], ['action']);
            }
        }

        if (self::copilot()) {
            $tools['crm_outlook'] = MamOutlook::tool($user,$tools['sales_by_stall']['function']['parameters']['properties']);
            if (AssistantSchedule::enabled() && $user->isOwner()) {
                $tools['crm_schedule'] = AssistantSchedule::tool();
            }
            if (AssistantKnowledge::enabled()) {
                $tools['crm_guide'] = self::tool('crm_guide', 'Tìm quy trình hoặc tài liệu hướng dẫn trong CRM và dẫn nguồn. Không dùng để lấy số liệu, sửa dữ liệu hay thực hiện giao dịch.', [
                    'related' => ['type'=>'array','maxItems'=>3,'items'=>['type'=>'string','minLength'=>3,'maxLength'=>100],'description'=>'Tối đa 3 cụm từ đồng nghĩa theo nghiệp vụ để tìm cả tài liệu và ghi chú đã duyệt, giữ tên riêng và điều kiện.'],
                    'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 150, 'description' => 'Từ khóa nghiệp vụ chính, ví dụ kiểm kê chốt ca hoặc xử lý phiếu thiếu.'],
                ], ['query']);
            }
            $tools['load_skills'] = SkillRegistry::tool($user);
        }

        return $tools;
    }

    /**
     * @param  array<string,array<string,mixed>>  $tools
     * @return array<string,mixed>
     */
    private static function analysis(User $user, array $tools): array
    {
        $fields = $tools['product_sales']['function']['parameters']['properties'];
        unset($fields['previous_position'], $fields['metric']);
        $metrics = array_keys(SalesReportQuestion::METRICS);
        if (CrmAccess::canView($user, 'stock')) {
            array_push($metrics, 'stock_qty', 'days_left', 'reorder_qty');
            $fields['target_days'] = ['type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'description' => 'Số ngày muốn đủ hàng để tính lượng cần nhập.'];
        }
        if (CrmAccess::canView($user, 'customers')) {
            $metrics[] = 'debt_balance';
        }
        $values = [...$metrics, 'previous', 'change', 'growth_pct'];
        $fields += [
            'group' => self::choice(['product', 'customer', 'stall', 'slot', 'summary', 'day']),
            'metrics' => ['type' => 'array', 'items' => self::choice($metrics), 'minItems' => 1, 'maxItems' => 6,
                'description' => 'Các chỉ số cần hiển thị. Chỉ số đầu là chỉ số so sánh. Sản phẩm: base_qty, orders_count, revenue, profit và tồn, ngày đủ bán, lượng cần nhập nếu có quyền. Khách: revenue, orders_count, new_debt và dư nợ nếu có quyền.'],
            'customer' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Tên đầy đủ khi nhóm theo khách.'],
            'compare' => self::choice(['previous_period', 'last_week', 'last_month', 'range', 'none']) + [
                'description' => 'previous_period là kỳ liền trước cùng số ngày, last_week và last_month là tuần và tháng trước trọn kỳ. range cần compare_from và compare_to.'],
            'compare_from' => ['type' => 'string', 'maxLength' => 10],
            'compare_to' => ['type' => 'string', 'maxLength' => 10],
            'sort' => self::choice($values),
            'conditions' => ['type' => 'array', 'maxItems' => 5, 'description' => 'Tất cả điều kiện đều phải đúng. Tăng trên 30% dùng growth_pct gt 30, giảm từ 10% dùng lte -10. Tồn dưới 2 ngày dùng days_left lt 2.',
                'items' => self::object(['field' => self::choice($values), 'op' => self::choice(['gt', 'gte', 'lt', 'lte', 'eq']),
                    'value' => ['type' => 'number', 'minimum' => -1e15, 'maximum' => 1e15]], ['field', 'op', 'value'])],
        ];

        return self::tool('crm_analyze', 'Phân tích dữ liệu CRM. So sánh hai kỳ, ghép bán hàng với tồn kho hoặc công nợ, nhiều chỉ số, lọc ngưỡng, xếp hạng, dự kiến nhập thêm. CRM tính trên toàn bộ kết quả trước khi giới hạn. Câu mới gửi group, metrics, period. Hỏi tiếp dùng mode=refine.', $fields, ['mode']);
    }

    /** @param list<string> $values
     * @return array<string,mixed>
     */
    private static function choice(array $values): array
    {
        return ['type' => 'string', 'enum' => $values];
    }

    /** @param array<string,mixed> $fields
     * @param  list<string>  $required
     * @return array<string,mixed>
     */
    private static function object(array $fields, array $required): array
    {
        return ['type' => 'object', 'properties' => $fields, 'required' => $required, 'additionalProperties' => false];
    }

    /** @param array<string,mixed> $fields
     * @param  list<string>  $required
     * @return array<string,mixed>
     */
    public static function tool(string $name, string $description, array $fields, array $required): array
    {
        return ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $description, 'parameters' => self::object($fields, $required),
        ]];
    }
}
