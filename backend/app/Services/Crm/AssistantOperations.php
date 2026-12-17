<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Danh sách cố định. AI chỉ chọn việc và gợi ý dữ liệu, không được chọn route, ID hay xác nhận. */
final class AssistantOperations
{
    public const TASKS = [
        'sale_create' => ['Tạo đơn bán tại vựa', 'owner', 'stall'],
        'sale_update' => ['Sửa đơn bán', 'owner', 'sale'],
        'sale_return' => ['Khách trả hàng', 'owner', 'sale'],
        'collection_create' => ['Thu nợ khách hàng', 'owner', 'customer'],
        'collection_update' => ['Sửa lần thu nợ', 'owner', 'collection'],
        'collection_reverse' => ['Đảo thu nợ', 'owner', 'collection'],
        'receipt_update' => ['Sửa phiếu nhập', 'receipts', 'receipt'],
        'receipt_send' => ['Gửi phiếu nháp cho vựa', 'receipts', 'receipt'],
        'receipt_cancel' => ['Hủy phiếu nhập', 'receipts', 'receipt'],
        'receipt_receive' => ['Nhận hàng thay vựa', 'receipts', 'receipt'],
        'receipt_short' => ['Xác nhận nhận thiếu', 'receipts', 'receipt'],
        'receipt_remove_line' => ['Xóa dòng không về hàng', 'receipts', 'receipt'],
        'receipt_prices' => ['Nhập giá trên phiếu', 'receipts', 'receipt'],
        'receipt_complete' => ['Hoàn tất phiếu nhập', 'receipts', 'receipt'],
        'expense_add' => ['Thêm chi phí phiếu nhập', 'receipts', 'receipt'],
        'expense_edit' => ['Sửa chi phí phiếu nhập', 'receipts', 'expense'],
        'expense_delete' => ['Xóa chi phí phiếu nhập', 'receipts', 'expense'],
        'lot_price' => ['Đổi giá bán mặc định của lô', 'stock', 'lot'],
        'adjust_stock' => ['Điều chỉnh tồn kho', 'adjustments', 'lot'],
        'shift_close' => ['Kiểm kê và chốt ca thay vựa', 'shifts', 'shift'],
        'shift_confirm' => ['Xác nhận tiền bàn giao ca', 'shifts', 'shift'],
        'customer_update' => ['Sửa thông tin khách hàng', 'customers', 'customer'],
        'payable_paid' => ['Đánh dấu đã trả nhà cung cấp', 'payables', 'payable'],
        'payable_unmark' => ['Bỏ đánh dấu đã trả', 'payables', 'payment'],
        'product_update' => ['Sửa sản phẩm và quy cách', 'cat_products', 'product'],
        'product_stop' => ['Ngừng bán sản phẩm', 'cat_products', 'product'],
        'product_reopen' => ['Mở lại sản phẩm', 'cat_products', 'product'],
        'product_delete' => ['Xóa vĩnh viễn sản phẩm chưa dùng', 'cat_products', 'product'],
        'supplier_update' => ['Sửa nhà cung cấp', 'cat_suppliers', 'supplier'],
        'supplier_stop' => ['Ngừng dùng nhà cung cấp', 'cat_suppliers', 'supplier'],
        'supplier_reopen' => ['Mở lại nhà cung cấp', 'cat_suppliers', 'supplier'],
        'stall_create' => ['Thêm vựa', 'cat_stalls', 'new'],
        'stall_update' => ['Sửa thông tin vựa', 'cat_stalls', 'stall'],
        'stall_stop' => ['Ngừng hoạt động vựa', 'cat_stalls', 'stall'],
        'stall_reopen' => ['Mở lại vựa', 'cat_stalls', 'stall'],
        'staff_create' => ['Thêm nhân viên vựa', 'cat_staff', 'new'],
        'staff_update' => ['Sửa nhân viên vựa', 'cat_staff', 'staff'],
        'staff_password' => ['Đặt lại mật khẩu nhân viên vựa', 'cat_staff', 'staff'],
        'staff_lock' => ['Khóa nhân viên vựa', 'cat_staff', 'staff'],
        'staff_unlock' => ['Mở khóa nhân viên vựa', 'cat_staff', 'staff'],
        'read_notification' => ['Đánh dấu đã đọc thông báo', 'self', 'notification'],
        'read_all' => ['Đọc tất cả thông báo', 'self', 'new'],
        'account_edit' => ['Sửa tài khoản của tôi', 'self', 'new'],
        'password' => ['Đổi mật khẩu của tôi', 'self', 'new'],
        'preferences' => ['Tùy chọn hướng dẫn tự động', 'self', 'new'],
        'devices_disable' => ['Tắt thông báo đẩy trên thiết bị', 'self', 'device'],
        'settings_edit' => ['Thay đổi cài đặt chung', 'owner', 'new'],
        'bank_key' => ['Tạo khóa webhook SePay mới', 'owner', 'new'],
        'bank_disable' => ['Tắt webhook SePay', 'owner', 'new'],
        'ai_settings' => ['Cấu hình và thử kết nối AI', 'owner', 'new'],
        'ai_disconnect' => ['Ngắt kết nối AI', 'owner', 'new'],
        'team_create' => ['Thêm nhân viên thương lái', 'team', 'new'],
        'team_edit' => ['Sửa nhân viên thương lái', 'team', 'team'],
        'team_password' => ['Đặt lại mật khẩu nhân viên thương lái', 'team', 'team'],
        'team_lock' => ['Khóa nhân viên thương lái', 'team', 'team'],
        'team_unlock' => ['Mở khóa nhân viên thương lái', 'team', 'team'],
        'team_authorize' => ['Phân quyền nhân viên thương lái', 'team', 'team'],
    ];

    /** @return array<string,string> */
    public static function menu(User $user): array
    {
        $menu = [];
        foreach (self::TASKS as $tool => [$title, $feature]) {
            if (str_starts_with($tool, 'expense_') && ! CrmAccess::seesCost($user)) {
                continue;
            }
            if ($tool === 'stall_create' && CrmAccess::stallIds($user) !== null) {
                continue;
            }
            if (match ($feature) {
                'self' => $user->usesCrm(),
                'owner' => $user->isOwner(),
                'team' => $user->isOwner() && CrmAccess::staffEnabled(),
                default => CrmAccess::canAct($user, $feature),
            }) {
                $menu[$tool] = $title;
            }
        }

        return $menu;
    }

    public static function authorize(User $user, string $tool): void
    {
        abort_unless(isset(self::menu($user)[$tool]), 403);
    }

    /** @return array<string,mixed> */
    public static function form(User $user, string $tool, ?string $target, string $query = '', string $stall = '', bool $lock = false, int $page = 1): array
    {
        self::authorize($user, $tool);
        [$title,,$kind] = self::TASKS[$tool];
        $selection = new AssistantSelection($user, $tool, $kind);
        if ($kind !== 'new' && ! $target) {
            return ['title' => $title] + $selection->search($query, $stall, $page);
        }
        if ($kind === 'new' && $target !== null) {
            self::invalid('Thao tác này không nhận mã đối tượng.');
        }
        $record = $kind === 'new' ? null : $selection->get((string) $target, $lock);
        $form = new AssistantForm($user, $tool, $record, $lock);
        $form->build();
        $label = $record ? $selection->label($record) : $user->name;
        $revision = hash_hmac('sha256', json_encode([$user->id, $tool, $target, $record?->getAttributes(), $label, $form->versions, $form->defaults], JSON_THROW_ON_ERROR), config('app.key'));

        return ['title' => $title, 'target' => $target, 'label' => $label, 'revision' => $revision, 'fields' => $form->fields, 'defaults' => $form->defaults, 'info' => $form->info, 'choose' => $kind !== 'new', 'ids' => $form->versions['unread'] ?? []];
    }

    /** @param array<string,mixed> $values
     * @return array{array<string,mixed>,list<string>,array<mixed>}
     */
    public static function prepare(User $user, string $tool, array $values, bool $lock): array
    {
        $target = $values['target'] ?? null;
        if (($target !== null && ! is_string($target)) || ! is_array($values['fields'] ?? null) || array_diff(array_keys($values), ['target', 'revision', 'fields'])) {
            self::invalid('Bạn mở lại bản soạn giúp mình nhé.');
        }
        $form = self::form($user, $tool, $target, lock: $lock);
        if (! isset($form['revision']) || $form['revision'] !== ($values['revision'] ?? null)) {
            self::invalid('Dữ liệu đã thay đổi. Tải lại bản soạn và kiểm tra lại giúp mình nhé.');
        }
        [$input,$changes] = AssistantForm::review($form['fields'], $form['defaults'], $values['fields']);
        if (isset($input['password_confirmation']) && $input['password'] !== $input['password_confirmation']) {
            self::invalid('Hai lần nhập mật khẩu chưa trùng nhau.');
        }
        if (MamTrade::handles($tool)) {
            [$input,$quote] = MamTrade::preview($user,$tool,(int) $target,$input,$lock);
            array_push($changes,...$quote);
        }
        if ($tool === 'team_authorize') {
            if ($input['stall_scope'] === 'selected' && ! $input['stall_ids']) {
                self::invalid('Bạn cần chọn vựa để phân quyền.');
            }
            if ($input['stall_scope'] === 'all' && $input['stall_ids']) {
                self::invalid('Bỏ chọn các vựa cụ thể khi cấp quyền tất cả vựa.');
            }
            if (! $input['can_view_cost'] && ($input['level_payables'] || $input['level_reports_hub'])) {
                self::invalid('Quyền công nợ nhà cung cấp và báo cáo thương lái cần bật xem giá vốn.');
            }
        }
        if ($tool === 'adjust_stock' && (float) $input['delta'] === 0.0) {
            self::invalid('Số lượng điều chỉnh phải khác 0.');
        }
        if (in_array($tool, ['receipt_send', 'receipt_update', 'receipt_prices'], true)) {
            $lines = array_column($form['fields'], null, 'key')['lines'];
            $packs = array_column($lines['columns'], null, 'key')['packaging_id']['packs'] ?? [];
            foreach ($input['lines'] as $i => $line) {
                if ($tool !== 'receipt_prices' && ((int) ($packs[$line['packaging_id']][0] ?? 0) !== (int) $line['product_id'] || $line['unit_base_qty'] <= 0 || $line['expected_qty'] < 0 || ($tool === 'receipt_send' && $line['expected_qty'] <= 0))) {
                    self::invalid('Kiểm tra quy cách và số lượng dòng '.($i + 1).'.');
                }
                foreach (['default_sale_price', 'bao_price', 'cost_price'] as $key) {
                    if (($line[$key] ?? null) === 0 || ($tool === 'receipt_prices' && ! isset($line[$key]) && isset($form['defaults']['lines'][$i][$key]))) {
                        self::invalid('Giá cần lớn hơn 0. Giữ nguyên giá đã có nếu không đổi.');
                    }
                }
            }
        }

        return [['target' => $target, 'input' => $input, 'ids' => $form['ids']], array_values([$form['title'].' · '.$form['label'], ...$form['info'], ...$changes]), [$form['revision']]];
    }

    public static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['draft' => $message]);
    }
}
