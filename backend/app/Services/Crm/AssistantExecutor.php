<?php

namespace App\Services\Crm;

use App\Http\Controllers\Crm\AccountController;
use App\Http\Controllers\Crm\AdjustmentController;
use App\Http\Controllers\Crm\Catalog\ProductController;
use App\Http\Controllers\Crm\Catalog\StallController;
use App\Http\Controllers\Crm\Catalog\StallStaffController;
use App\Http\Controllers\Crm\Catalog\SupplierController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\PayableController;
use App\Http\Controllers\Crm\ReceiptController;
use App\Http\Controllers\Crm\ReceiptExpenseController;
use App\Http\Controllers\Crm\ShiftController;
use App\Http\Controllers\Crm\StockController;
use App\Http\Controllers\Crm\System\NotificationController;
use App\Http\Controllers\Crm\System\SettingsController;
use App\Http\Controllers\Crm\System\TeamController;
use App\Http\Controllers\Crm\System\TourController;
use App\Http\Controllers\Crm\System\TransferController;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\PushInstallation;
use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\PushInstallations;
use App\Support\SepayWebhook;
use Illuminate\Http\Request;

/** Gọi đúng bộ xử lý đã kiểm tra nghiệp vụ của CRM sau khi khóa và so lại bản đã duyệt. */
final class AssistantExecutor
{
    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public static function execute(User $user, string $tool, #[\SensitiveParameter] array $data): array
    {
        $id = (string) $data['target'];
        $input = $data['input'];
        if (MamTrade::handles($tool)) {
            return MamTrade::save($user,$tool,(int) $id,$input);
        }
        switch ($tool) {
            case 'read_all':
                $user->unreadNotifications()->whereKey($data['ids'])->update(['read_at' => now()]);

                return ['message' => 'Đã đánh dấu đã đọc '.count($data['ids']).' thông báo.'];
            case 'devices_disable':
                $device = PushInstallation::query()->where('user_id', $user->id)->where('platform', 'web')->findOrFail($id);
                PushInstallations::remove($user, $device->installation_id);

                return ['message' => 'Đã tắt thông báo đẩy trên trình duyệt đã chọn.'];
            case 'receipt_update':case 'receipt_send':
                $input['send'] = $tool === 'receipt_send';
                break;
            case 'adjust_stock':
                $input['lot_id'] = (int) $id;
                break;
            case 'payable_paid':
                $input['items'] = array_map(fn ($supplier) => ['receipt_id' => (int) $id, 'supplier_id' => (int) $supplier], $input['suppliers']);
                break;
            case 'team_authorize':
                foreach (array_keys(CrmAccess::FEATURES) as $key) {
                    $input['levels'][$key] = (int) $input['level_'.$key];
                }
                break;
            case 'ai_settings':
                $input['save'] = true;
                break;
        }

        $request = Request::create('/', 'POST', [], request()->cookies->all(), [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($input, JSON_THROW_ON_ERROR));
        $request->setLaravelSession(request()->session());
        $request->setUserResolver(fn () => $user);
        $account = fn () => User::query()->findOrFail($id);
        $document = fn () => Receipt::query()->findOrFail($id);
        if ($tool === 'expense_edit' || $tool === 'expense_delete') {
            $expense = ReceiptExpense::query()->findOrFail($id);
            $receipt = Receipt::query()->findOrFail($expense->receipt_id);
            $controller = app(ReceiptExpenseController::class);
            if ($tool === 'expense_edit') {
                $controller->update($request, $receipt, $expense);
            } else {
                $controller->destroy($request, $receipt, $expense);
            }

            return ['message' => $request->session()->pull('success')];
        }
        match ($tool) {
            'product_update' => app(ProductController::class)->update($request, Product::query()->findOrFail($id)),
            'product_stop' => app(ProductController::class)->stop($request, Product::query()->findOrFail($id)),
            'product_reopen' => app(ProductController::class)->reopen($request, Product::query()->findOrFail($id)),
            'product_delete' => app(ProductController::class)->destroy($request, Product::query()->findOrFail($id)),
            'supplier_update' => app(SupplierController::class)->update($request, Supplier::query()->findOrFail($id)),
            'supplier_stop' => app(SupplierController::class)->stop($request, Supplier::query()->findOrFail($id)),
            'supplier_reopen' => app(SupplierController::class)->reopen($request, Supplier::query()->findOrFail($id)),
            'customer_update' => app(CustomerController::class)->update($request, Customer::query()->findOrFail($id)),
            'stall_create' => app(StallController::class)->store($request),
            'stall_update' => app(StallController::class)->update($request, Stall::query()->findOrFail($id)),
            'stall_stop' => app(StallController::class)->stop($request, Stall::query()->findOrFail($id)),
            'stall_reopen' => app(StallController::class)->reopen($request, Stall::query()->findOrFail($id)),
            'receipt_send','receipt_update' => app(ReceiptController::class)->update($request, $document()),
            'receipt_cancel' => app(ReceiptController::class)->cancel($request, $document()),
            'receipt_receive' => app(ReceiptController::class)->receive($request, $document()),
            'receipt_prices' => app(ReceiptController::class)->prices($request, $document()),
            'receipt_short' => app(ReceiptController::class)->confirmShort($request, $document()),
            'receipt_complete' => app(ReceiptController::class)->complete($request, $document()),
            'receipt_remove_line' => app(ReceiptController::class)->destroyLine($request, $document(), (int) $input['line']),
            'expense_add' => app(ReceiptExpenseController::class)->store($request, $document()),
            'adjust_stock' => app(AdjustmentController::class)->store($request),
            'lot_price' => app(StockController::class)->updateDefaultPrice($request, Lot::query()->findOrFail($id)),
            'payable_paid' => app(PayableController::class)->pay($request),
            'payable_unmark' => app(PayableController::class)->unmark($request, SupplierPayment::query()->findOrFail($id)),
            'shift_close' => app(ShiftController::class)->close($request, Shift::query()->findOrFail($id)),
            'shift_confirm' => app(ShiftController::class)->confirm($request, Shift::query()->findOrFail($id)),
            'staff_create' => app(StallStaffController::class)->store($request),
            'staff_update' => app(StallStaffController::class)->update($request, $account()),
            'staff_password' => app(StallStaffController::class)->password($request, $account()),
            'staff_lock' => app(StallStaffController::class)->lock($request, $account()),
            'staff_unlock' => app(StallStaffController::class)->unlock($request, $account()),
            'team_create' => app(TeamController::class)->store($request),
            'team_edit' => app(TeamController::class)->update($request, $account()),
            'team_password' => app(TeamController::class)->password($request, $account()),
            'team_lock' => app(TeamController::class)->lock($request, $account()),
            'team_unlock' => app(TeamController::class)->unlock($request, $account()),
            'team_authorize' => app(TeamController::class)->updatePermissions($request, $account()),
            'read_notification' => app(NotificationController::class)->read($request, $id),
            'password' => app(AccountController::class)->password($request),
            'account_edit' => app(AccountController::class)->update($request),
            'preferences' => app(TourController::class)->auto($request),
            'settings_edit' => app(SettingsController::class)->update($request),
            'bank_key' => app(TransferController::class)->generateKey($request),
            'bank_disable' => app(TransferController::class)->disable($request),
            'ai_settings' => app(SettingsController::class)->ai($request, app(ReportAiSettings::class), app(OpenAiToolClient::class)),
            'ai_disconnect' => app(SettingsController::class)->disconnectAi(app(ReportAiSettings::class)),
            default => abort(403)
        };
        $message = match ($tool) {
            'preferences' => 'Đã lưu tùy chọn hướng dẫn.',
            'ai_settings' => 'Đã thử kết nối và lưu cấu hình AI.',
            'ai_disconnect' => 'Đã ngắt kết nối AI.',
            default => $request->session()->pull('success', 'Đã thực hiện yêu cầu.'),
        };
        $result = ['message' => $message];
        if ($tool === 'bank_key') {
            $result['secret'] = SepayWebhook::key();
        }
        if (str_starts_with($tool, 'receipt_')) {
            $result['status'] = $document()->status->value;
        }

        return $result;
    }
}
