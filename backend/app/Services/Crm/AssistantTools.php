<?php

namespace App\Services\Crm;

use App\Models\User;

final class AssistantTools
{
    public const RECEIPT_QUESTIONS = ['product', 'supplier', 'packaging', 'quantity', 'price', 'stall', 'receipt_date', 'duplicate_handling'];

    public const ACTIONS = [
        'product_create' => 'cat_products',
        'receipt_create' => 'receipts',
        'supplier_create' => 'cat_suppliers',
        'customer_create' => 'customers',
        'announcement_send' => 'notifications',
    ];

    public static function authorize(User $user, string $tool): void
    {
        if ($tool === 'mam_schedule') {
            abort_unless(AssistantSchedule::enabled() && $user->is_active && $user->isOwner() && CrmAccess::canView($user, 'reports_stall'), 403);

            return;
        }
        if ($tool==='mam_document') {
            abort_unless(AssistantKnowledge::enabled() && $user->isOwner() && CrmAccess::canView($user,'reports_stall'),403);

            return;
        }
        if ($tool === 'business_memory') {
            abort_unless(AssistantAgentTools::enabled() && $user->isOwner() && CrmAccess::canView($user, 'reports_stall'), 403);

            return;
        }
        if (isset(AssistantOperations::TASKS[$tool])) {
            AssistantOperations::authorize($user, $tool);

            return;
        }
        abort_unless(isset(self::ACTIONS[$tool]) && CrmAccess::canAct($user, self::ACTIONS[$tool]), 403);
    }

    /**
     * AI chỉ chọn khóa gợi ý. CRM quyết định nhãn và thao tác được phép mở.
     *
     * @return array<string,array{kind:string,key:string,label:string}>
     */
    public static function suggestions(User $user): array
    {
        $allowed = [];
        $reads = AssistantDirectory::resources($user);
        foreach ([
            'tasks' => 'Xem việc cần xử lý',
            'receipts' => 'Xem phiếu nhập',
            'receipts_overdue' => 'Xem phiếu quá hạn báo giá',
            'shifts_open' => 'Xem ca đang mở',
            'shifts_due' => 'Xem ca trễ chưa chốt',
            'shifts_pending' => 'Xem ca chờ xác nhận',
            'stock_aging' => 'Xem hàng tồn lâu',
            'customer_ledger' => 'Xem sổ công nợ khách',
            'payables' => 'Xem nợ nhà cung cấp',
            'products' => 'Xem danh sách sản phẩm',
            'dashboard' => 'Xem tổng quan vựa 7 ngày qua',
        ] as $key => $label) {
            if (in_array($key, $reads, true)) {
                $allowed[$key] = ['kind' => 'lookup', 'key' => $key, 'label' => $label];
            }
        }
        foreach ([
            'product_create' => 'Thêm sản phẩm',
            'supplier_create' => 'Thêm nhà cung cấp',
            'customer_create' => 'Thêm khách hàng',
            'receipt_create' => 'Lập phiếu từ ảnh hoặc tin nhắn',
            'announcement_send' => 'Soạn thông báo',
        ] as $key => $label) {
            if (CrmAccess::canAct($user, self::ACTIONS[$key])) {
                $allowed[$key] = ['kind' => 'draft', 'key' => $key, 'label' => $label];
            }
        }
        $operations = AssistantOperations::menu($user);
        foreach (['receipt_receive', 'receipt_prices', 'adjust_stock', 'shift_close', 'shift_confirm'] as $key) {
            if (isset($operations[$key])) {
                $allowed[$key] = ['kind' => 'operation', 'key' => $key, 'label' => $operations[$key]];
            }
        }

        return $allowed;
    }

    /** Chỉ cấp đúng trường đang hỏi. Không cấp công cụ nghiệp vụ, mã bản ghi hay dữ liệu danh mục.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function receiptAnswer(User $user, string $field): array
    {
        $properties = match ($field) {
            'supplier' => ['supplier' => self::text(120, 'Tên hoặc mã nhà cung cấp, không lấy tên xe.')],
            'product' => ['product' => self::text(120, 'Tên đầy đủ của sản phẩm, kể cả loại. Su là su su.')],
            'packaging' => ['packaging' => self::text(60, 'Quy cách hàng, giữ cả cỡ. Ví dụ kết trung.')],
            'quantity' => ['quantity' => ['type' => 'number', 'minimum' => 0.001, 'maximum' => 1000000, 'description' => 'Số lượng của riêng phần hàng này.']],
            'price' => self::prices($user),
            'stall' => ['stall' => self::text(100, 'Tên hoặc mã vựa nhận hàng.')],
            'receipt_date' => ['receipt_date' => self::text(10, 'Ngày nhập dạng YYYY-MM-DD.')],
            'duplicate_handling' => ['duplicate_handling' => self::options(['combine_equal', 'separate']) + ['description' => 'Gộp khi cùng quy cách và giá hoặc tách các phần trùng sang phiếu riêng.']],
            default => ReportTools::invalid(),
        };
        if ($field === 'product' && CrmAccess::canAct($user, 'cat_products')) {
            $properties['open_product_draft'] = [
                'type' => 'boolean',
                'description' => 'Chỉ trả true nếu người dùng muốn thêm mới sản phẩm đang hỏi mà không đưa tên khác. Chỉ mở bản soạn, không lưu.',
            ];
        }

        return ['receipt_answer' => ['type' => 'function', 'function' => [
            'name' => 'receipt_answer', 'description' => 'Chỉ điền một giá trị được hỏi. Bỏ trống nếu chưa rõ.',
            'parameters' => self::object($properties),
        ]]];
    }

    /** @return array<string,array<string,mixed>> */
    private static function prices(User $user): array
    {
        $prices = [];
        foreach (['default_sale_price' => 'giá bán', 'bao_price' => 'giá báo cho lái', 'cost_price' => 'giá vốn'] as $field => $label) {
            if ($field !== 'cost_price' || CrmAccess::seesCost($user)) {
                $prices[$field] = ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000000000, 'description' => 'Chỉ điền nếu ghi rõ '.$label.' tính bằng đồng.'];
            }
        }

        return $prices;
    }

    /** @return array<string,array<string,mixed>> */
    public static function available(User $user): array
    {
        $tools = [];
        $add = static function (string $name, string $about, array $fields, array $required = []) use (&$tools, $user): void {
            if (isset(self::ACTIONS[$name]) && ! CrmAccess::canAct($user, self::ACTIONS[$name])) {
                return;
            }
            $tools[$name] = ['type' => 'function', 'function' => [
                'name' => $name, 'description' => $about,
                'parameters' => self::object($fields, array_values($required)),
            ]];
        };
        $add('crm_reply', 'Trò chuyện với quản lý. Chào hỏi, cảm ơn, hỏi thêm, hướng dẫn dùng CRM hoặc soạn nội dung để sao chép. Khi người dùng muốn tra cứu hoặc thao tác, dùng công cụ tương ứng. Chủ đề khác chọn outside_crm, bỏ message và next.', [
            'topic' => self::options(['greeting', 'crm_help', 'clarification', 'crm_draft', 'outside_crm']),
            'message' => self::text(4000, 'Câu trả lời tiếng Việt thân thiện, gọn. Chỉ bỏ trống khi ngoài phạm vi.'),
            'next' => self::options(array_keys(self::suggestions($user))) + [
                'description' => 'Tùy chọn cho greeting hoặc crm_help. Chọn một nút để người dùng tự mở công việc liên quan. Không dùng khi cần giữ bộ lọc cụ thể.',
            ],
        ], ['topic']);

        $add('open_crm', 'Chỉ khi muốn xem một trang của CRM. Nếu muốn thay đổi dữ liệu, chọn công cụ soạn tương ứng.', [
            'page' => self::options(array_keys(AssistantDirectory::pages($user))),
        ], ['page']);
        $resources = AssistantDirectory::resources($user);
        if ($resources) {
            $shifts = in_array('shifts_open', $resources, true);
            $dated = array_intersect([...AssistantInsights::DATED, ...AssistantInsights::OPTIONAL_PERIOD], $resources);
            $add('crm_lookup', 'Tra danh mục, thông tin khách, nhân viên, đơn bán, hàng trả, mã và trạng thái phiếu, hộp thư, việc cần làm, số ca đang mở, ca trễ hoặc ca chờ xác nhận. tasks là số việc đang chờ theo nhóm. Dùng receipts_waiting cho phiếu chờ nhận, receipts_short cho phiếu nhận thiếu, receipts_over cho phiếu nhận dư hàng, receipts_overdue cho phiếu quá hạn báo giá, receipts_missing_cost cho phiếu thiếu giá vốn nếu được cấp. payables là tiền chưa trả từng nhà cung cấp, nếu có quyền. Chi tiết phiếu dùng receipt_detail, sổ nợ customer_ledger, lô tồn lâu stock_aging, tồn chốt closed_lots, lợi nhuận lô lot_profit, lợi nhuận thương lái hub_profit, hao hụt shrinkage, hộp thư notifications, đã gửi announcements, nhật ký activity. Không dùng để tính thống kê bán hàng.', [
                'resource' => self::options($resources) + ($shifts ? [
                    'description' => 'Đếm hoặc liệt kê ca đang mở dùng shifts_open, mặc định mọi ngày. shifts_due chỉ gồm ca trễ, shifts_pending là ca đã chốt chờ xác nhận. shifts là lịch sử mọi trạng thái.',
                ] : []),
                'query' => self::text(120, 'Một phần tên hoặc mã chứng từ cần tìm. Không có thì liệt kê gần nhất.'),
                'period' => self::options(['today', 'yesterday', 'day_before_yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'last_days', 'range']),
                'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 366, 'description' => 'Chỉ dùng với last_days. Kỳ chỉ áp dụng cho '.implode(', ', $dated)],
                'from' => self::text(10, 'YYYY-MM-DD'), 'to' => self::text(10, 'YYYY-MM-DD'),
                'status' => self::options(['draft', 'waiting', 'received', 'short', 'completed', 'cancelled']) + ['description' => 'Chỉ dùng cho receipts và receipt_detail.'],
                'stall' => self::text(100, 'Mã hoặc tên vựa nếu có.'),
            ] + ($shifts ? [
                'slot' => self::options(['morning', 'night', 'full', 'all']) + ['description' => 'Lọc ca sáng, ca tối, ca ngày hoặc mọi ca. Chỉ dùng cho shifts_open, shifts_due, shifts_pending.'],
            ] : []), ['resource']);
        }

        $note = self::text(500);
        $name = self::text(120);
        $contact = ['name' => $name, 'phone' => self::text(30), 'note' => $note];
        $stall = self::text(100, 'Tên hoặc mã vựa nguyên văn. Nếu chưa biết thì bỏ qua.');
        $number = ['type' => 'number', 'minimum' => 0.001, 'maximum' => 1000000];
        $add('product_create', 'Soạn sản phẩm mới và quy cách. Mỗi quy cách có tên, đơn vị bán và số đơn vị gốc trong một đơn vị bán. Không tự suy đoán hệ số.', [
            'name' => $name, 'base_unit' => self::text(20), 'note' => $note,
            'packagings' => self::rows(['label' => self::text(60), 'unit_name' => self::text(20), 'base_qty' => $number], 30),
        ]);
        $add('supplier_create', 'Soạn nhà cung cấp mới.', $contact + ['address' => self::text(255)]);
        $add('customer_create', 'Soạn khách hàng mới tại một vựa.', $contact + ['stall' => $stall]);

        $line = [
            'product' => $name, 'supplier' => $name, 'packaging' => self::text(60, 'Quy cách hoặc đơn vị ghi trong nguồn, ví dụ kg, bao 20 kg.'),
            'quantity' => $number, 'note' => $note,
        ] + self::prices($user);
        $operations = AssistantOperations::menu($user);
        $changes = $contact + ['code' => self::text(20), 'base_unit' => self::text(20), 'address' => self::text(255), 'reason' => $note, 'kind' => self::text(100), 'is_active' => ['type' => 'boolean'],
            'shift_mode' => self::options(['one', 'two']), 'paid_on' => self::text(10), 'receipt_date' => self::text(10), 'payment_method' => self::options(['cash', 'transfer']),
            'received_amount' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 999999999999],
            'unit' => self::text(60, 'Đơn vị nguyên văn đi kèm số điều chỉnh tồn hoặc giá bán, ví dụ kg hay thùng. Không tự đổi đơn vị.'),
            'delta' => ['type' => 'number', 'minimum' => -1000000, 'maximum' => 1000000, 'description' => 'Chênh lệch tồn theo đơn vị nhập. Âm khi giảm, dương khi tăng.'],
            'default_sale_price' => $line['default_sale_price']];
        if (CrmAccess::seesCost($user)) {
            $changes['amount'] = ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000000000];
        }
        if (isset($operations['sale_create'])) {
            $money = ['type'=>'integer','minimum'=>0,'maximum'=>100000000000];
            $changes['cash_given']=$money;
            $changes['extra_cash']=$money;
            $changes['customer']=$name;
            $changes['amount']=['minimum'=>1]+$money;
            $line['unit_price']=['type'=>'integer','minimum'=>1,'maximum'=>1000000000];
        }
        $add('crm_operation', 'Soạn một thao tác trong chat kể cả khi chưa đủ dữ liệu. receipt áp dụng cho phiếu nhập hiện có, receipt_short xác nhận thiếu, receipt_prices sửa giá, expense là chi phí phiếu, lot_price giá bán mặc định lô, adjust_stock điều chỉnh tồn, payable_paid đánh dấu đủ tiền nhà cung cấp, shift_close chốt ca, shift_confirm xác nhận tiền, staff là nhân viên vựa, team là nhân viên thương lái. Chỉ điền các thay đổi rõ ràng. Dùng lines cho số lượng và giá theo từng sản phẩm. Mật khẩu, khóa và quyền do admin tự điền.', [
            'operation' => self::options(array_keys($operations)),
            'query' => self::text(120, 'Mã phiếu, mã lô, tên cũ hoặc tên đối tượng cần tìm, không gồm tên vựa nếu đã có stall. Không tự tạo ID.'),
            'stall' => $stall, 'fields' => self::object($changes),
            'lines' => self::rows($line + ['received_qty' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000000], 'counted_qty' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000000]], 200),
        ], ['operation']);
        unset($line['unit_price']);
        $part = $line;
        $part['product'] = self::text(120, 'Tên hàng gốc, tách riêng tên nhà vườn và loại hàng. Nếu chưa rõ tên hàng, đánh dấu product trong unclear.');
        $part['variant'] = self::text(60, 'Loại sản phẩm trong nguồn, ví dụ VIP, tơ, bình, bói, cột dây. Mỗi loại là một sản phẩm riêng. Nếu không ghi loại thì bỏ trường.');
        $part['marking'] = self::text(100, 'Dấu sơn của riêng phần hàng này, ví dụ sơn trắng. Bỏ trường nếu không có.');
        $part['source'] = self::text(500, 'Trích nguyên văn riêng phần hàng này để đối chiếu. Giữ chữ viết tắt, lỗi chính tả, số lượng và tên xe. Bỏ tên người gửi và giờ gửi.');
        $part['note'] = self::text(500, 'Xe vận chuyển, mô tả vườn chưa rõ tên và ghi chú khác. Loại hàng và dấu sơn đã có trường riêng.');
        $part['supplier'] = self::text(120, 'Tên nhà cung cấp của phần hàng này. Giữ đầy đủ tên riêng sau mặt hàng kể cả nhiều từ. Bỏ qua nếu chỉ biết tên xe, người nhắn hoặc mô tả vườn mới.');
        $part['wording'] = self::object(['product' => $name, 'supplier' => $name, 'packaging' => self::text(60)]) + [
            'description' => 'Chỉ khi có chữ viết tắt lạ hoặc tên, quy cách chưa rõ nghĩa nhưng đọc được chữ gốc. Chép đúng cụm từ ngắn của từng mục, không chép nguyên dòng, số lượng, giá, tên xe hay người gửi.',
        ];
        $part['unclear'] = ['type' => 'array', 'items' => self::options(['product', 'supplier', 'quantity', 'packaging', 'price']), 'maxItems' => 5,
            'description' => 'Chỉ liệt kê các mục đọc không chắc để hỏi lại riêng cho phần này. Thiếu giá thì bỏ qua, có giá mơ hồ mới đánh dấu price.'];
        $add('receipt_create', 'Soạn nháp phiếu nhập từ yêu cầu, ảnh hoặc đoạn chat Zalo, Telegram. Đọc đủ các tin, mỗi lượng hàng riêng là một dòng kể cả khi có dấu +. Không cộng gộp, không thêm dòng tổng, không tự điền dữ liệu thiếu. Không gửi phiếu.', [
            'stall' => $stall, 'receipt_date' => self::text(10, 'YYYY-MM-DD'), 'supplier' => $name, 'note' => $note,
            'lines' => self::rows($part, 200), 'warnings' => self::text(800, 'Các phần mờ, thiếu, giá chưa rõ loại hoặc chi tiết cần đối chiếu.'),
        ]);
        $add('announcement_send', 'Soạn thông báo để admin duyệt và gửi cho nhân viên các vựa trong CRM. Chỉ chọn tất cả nếu được yêu cầu rõ ràng.', [
            'title' => self::text(150), 'body' => self::text(2000),
            'stalls' => ['type' => 'array', 'items' => self::text(100), 'maxItems' => 500],
            'all_stalls' => ['type' => 'boolean'],
        ]);

        return $tools;
    }

    /** @param array<string,mixed> $fields
     * @param  list<string>  $required
     * @return array<string,mixed>
     */
    private static function object(array $fields, array $required = []): array
    {
        return ['type' => 'object', 'properties' => $fields, 'required' => $required, 'additionalProperties' => false];
    }

    /** @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private static function rows(array $fields, int $max): array
    {
        return ['type' => 'array', 'items' => self::object($fields), 'maxItems' => $max];
    }

    /** @return array<string,mixed> */
    private static function text(int $max, string $description = ''): array
    {
        return ['type' => 'string', 'maxLength' => $max, 'description' => $description];
    }

    /** @param list<string> $values
     * @return array<string,mixed>
     */
    private static function options(array $values): array
    {
        return ['type' => 'string', 'enum' => $values];
    }

    /**
     * @param  array<string,mixed>  $spec
     * @param  string  $path  Tên công cụ rồi tên tham số, để lượt gọi lại biết sai ở đâu. Chỉ gồm tên có trong danh sách CRM cấp.
     */
    public static function check(array $spec, mixed $value, string $path = ''): void
    {
        $valid = match ($spec['type']) {
            'object' => is_array($value) && array_diff($spec['required'], array_keys($value)) === [] && array_diff(array_keys($value), array_keys($spec['properties'])) === [],
            'array' => is_array($value) && array_is_list($value) && count($value) >= ($spec['minItems'] ?? 0) && count($value) <= $spec['maxItems'],
            'string' => is_string($value) && mb_strlen(trim($value)) >= ($spec['minLength'] ?? 0) && mb_strlen($value) <= ($spec['maxLength'] ?? 100) && (! isset($spec['enum']) || in_array($value, $spec['enum'], true)),
            'boolean' => is_bool($value),
            'integer','number' => (is_int($value) || ($spec['type'] === 'number' && is_float($value))) && $value >= $spec['minimum'] && $value <= $spec['maximum'],
            default => false,
        };
        if (! $valid) {
            ReportTools::invalid(self::reason($spec, $value, $path));
        }
        if (is_array($value)) {
            foreach ($value as $key => $part) {
                self::check($spec['type'] === 'object' ? $spec['properties'][$key] : $spec['items'], $part,
                    $spec['type'] === 'object' ? ltrim($path.'.'.$key, '.') : $path.'[]');
            }
        }
    }

    /**
     * Lý do CRM từ chối, viết từ khuôn tham số. Không chép giá trị hay tên trường AI tự đặt.
     *
     * @param  array<string,mixed>  $spec
     */
    private static function reason(array $spec, mixed $value, string $path): string
    {
        $where = $path === '' ? 'Tham số' : 'Phần '.$path;
        if ($spec['type'] === 'object' && is_array($value)) {
            $missing = array_diff($spec['required'], array_keys($value));
            if ($missing) {
                return $where.' thiếu '.implode(', ', $missing).'.';
            }

            return $where.' có trường ngoài danh sách. Chỉ dùng: '.implode(', ', array_slice(array_keys($spec['properties']), 0, 30)).'.';
        }

        return $where.' '.match ($spec['type']) {
            'object' => 'cần là một đối tượng.',
            'array' => 'cần là danh sách có từ '.($spec['minItems'] ?? 0).' đến '.$spec['maxItems'].' phần tử.',
            'string' => 'cần là chuỗi'.(isset($spec['enum'])
                ? ' thuộc các giá trị: '.implode(', ', array_slice($spec['enum'], 0, 30)).'.'
                : ' dài từ '.($spec['minLength'] ?? 0).' đến '.($spec['maxLength'] ?? 100).' ký tự.'),
            'boolean' => 'cần là true hoặc false.',
            'integer', 'number' => 'cần là số'.($spec['type'] === 'integer' ? ' nguyên' : '').' từ '.$spec['minimum'].' đến '.$spec['maximum'].'.',
            default => 'không đúng định dạng.',
        };
    }
}
