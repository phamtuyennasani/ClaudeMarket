<?php

namespace App\Ai\Skills;

use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ReportTools;

/** Khai báo do dự án quản lý. Chỉ đọc hướng dẫn đã đăng ký, không thực thi nội dung. */
final class SkillRegistry
{
    public const VERSION = 1;

    // Mô tả, quyền xem, công cụ chuyên biệt. Công cụ chung vẫn lọc theo tài khoản.
    private const SKILLS = [
        'sales' => ['Bán hàng và trả hàng', 'reports_stall', ['product_sales', 'customer_sales', 'sales_by_shift', 'sales_by_day', 'sales_by_stall', 'sales_summary']],
        'inventory' => ['Kho, hao hụt, nhập thêm', 'stock', ['current_stock', 'restock_draft', 'receipt_create']],
        'finance' => ['Dòng tiền, lãi, chi phí', 'reports_stall', ['sales_by_shift', 'sales_by_day', 'sales_by_stall', 'sales_summary']],
        'debt' => ['Công nợ khách và nhà vườn', 'customers', ['customer_debt', 'customer_sales', 'customer_create']],
        'shifts' => ['Ca, kiểm kê, bàn giao', 'shifts', ['sales_by_shift', 'sales_summary']],
        'receipts' => ['Phiếu nhập từ ảnh và tin nhắn', 'receipts', ['receipt_create']],
        'suppliers' => ['Nhà vườn, giao thiếu', 'cat_suppliers', ['supplier_create', 'receipt_create']],
        'catalog' => ['Sản phẩm và quy cách', 'cat_products', ['product_create']],
        'staff' => ['Nhân viên và phân quyền', 'cat_staff', []],
        'notifications' => ['Thông báo và nhắc việc', 'notifications', ['announcement_send']],
        'management' => ['Phân tích liên nghiệp vụ', 'reports_stall', ['sales_summary', 'sales_by_stall', 'sales_by_day', 'customer_sales', 'product_sales', 'current_stock', 'customer_debt', 'restock_draft']],
    ];

    /** @return array<string,string> */
    public static function available(User $user): array
    {
        $allowed = [];
        foreach (self::SKILLS as $key => [$title, $feature]) {
            if (CrmAccess::canView($user, $feature) || ($key === 'debt' && CrmAccess::canView($user, 'payables'))) {
                $allowed[$key] = $title;
            }
        }

        return $allowed;
    }

    /** @return array<string,mixed> */
    public static function tool(User $user): array
    {
        $allowed = self::available($user);
        $legend = [];
        foreach ($allowed as $name => $title) {
            $legend[] = $name.' ('.$title.')';
        }

        return AssistantAgentTools::tool('load_skills',
            'Chỉ khi cần đối chiếu quy tắc nghiệp vụ phức tạp trước khi chọn công cụ. Đã rõ thì gọi công cụ trực tiếp. '.implode(', ', $legend),
            ['skills' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'items' => ['type' => 'string', 'enum' => array_keys($allowed)]]], ['skills']);
    }

    /** @param list<string> $names
     * @param  array<string,array<string,mixed>>  $tools
     * @return array{string,array<string,array<string,mixed>>}
     */
    public static function load(User $user, array $names, array $tools): array
    {
        $names = array_unique($names);
        if (! $names || count($names) > 3 || array_diff($names, array_keys(self::available($user)))) {
            ReportTools::invalid();
        }
        $selected = ['crm_schedule','crm_guide','crm_lookup', 'current_record', 'crm_reply', 'open_crm', 'crm_analyze', 'crm_investigate',
            'query_analytics', 'crm_operation', 'crm_memory'];
        $rules = ['Hướng dẫn nghiệp vụ CRM phiên bản '.self::VERSION.'.'];
        foreach ($names as $key) {
            $guide = __DIR__.'/'.$key.'/SKILL.md';
            if (! is_file($guide)) {
                ReportTools::invalid('Thiếu hướng dẫn nghiệp vụ. Bạn thử lại sau nhé.');
            }
            $rules[] = trim((string) file_get_contents($guide));
            array_push($selected, ...self::SKILLS[$key][2]);
        }

        $subset = array_intersect_key($tools, array_flip($selected));
        if (isset($tools['crm_read_plan'])) {
            $plan = $tools['crm_read_plan'];
            $plan['function']['parameters']['properties']['steps']['items']['properties']['tool']['enum'] =
                array_values(array_filter(array_keys($subset), AssistantAgentTools::readable(...)));
            $subset['crm_read_plan'] = $plan;
        }

        return [implode("\n", $rules), $subset];
    }
}
