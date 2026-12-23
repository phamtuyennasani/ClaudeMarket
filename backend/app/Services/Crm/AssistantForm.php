<?php

namespace App\Services\Crm;

use App\Enums\ShiftExpenseKind;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Banks;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\SepayWebhook;
use Illuminate\Database\Eloquent\Model;

final class AssistantForm extends AssistantFields
{
    public function __construct(private User $user, private string $tool, private ?Model $record, private bool $lock) {}

    /** @return array<int,string> */
    private function stalls(bool $all = false): array
    {
        $options = [];
        foreach (CrmAccess::stalls($this->user) as $s) {
            if ($all || $s['is_active']) {
                $options[$s['id']] = $s['code'].' · '.$s['name'];
            }
        }

        return $options;
    }

    public function build(): void
    {
        $tool = $this->tool;
        $r = $this->record;
        if (MamTrade::handles($tool) && $r) {
            MamTrade::form($this,$tool,$r,$this->lock);
            return;
        }
        if ($r instanceof Receipt && str_starts_with($tool, 'receipt_')) {
            $this->receipt($r);

            return;
        }
        if ($r instanceof Shift) {
            $this->shift($r);

            return;
        }
        $current = $tool === 'account_edit' ? $this->user : $r;
        switch ($tool) {
            case 'product_update':
                if (! $r instanceof Product) {
                    abort(404);
                }
                $this->add('name', 'Tên sản phẩm', $r->name, 'text', true);
                $this->add('base_unit', 'Đơn vị gốc', $r->base_unit, 'text', true);
                $this->add('note', 'Ghi chú', $r->note);
                if ($r->image_path) {
                    $this->add('remove_image', 'Gỡ ảnh sản phẩm', false, 'checkbox', true);
                }
                $cols = new AssistantFields;
                $cols->add('id', '', null, 'fixed');
                $cols->add('label', 'Tên quy cách', null, 'text', true);
                $cols->add('unit_name', 'Đơn vị bán', null, 'text', true);
                $cols->add('base_qty', 'Hệ số', null, 'qty', true);
                $packs = [];
                foreach ($r->packagings()->where('is_active', true)->when($this->lock, fn ($q) => $q->lockForUpdate())->get() as $pack) {
                    $packs[] = ['id' => $pack->id, 'label' => $pack->label, 'unit_name' => $pack->unit_name, 'base_qty' => Qty::num($pack->base_qty)];
                }
                $this->table('packagings', 'Quy cách', $cols, $packs, 30, 1);
                break;
            case 'product_delete':
                $this->info[] = 'Sản phẩm và các quy cách sẽ bị xóa vĩnh viễn. CRM từ chối nếu đã có giao dịch.';
                break;
            case 'supplier_update':
            case 'customer_update':
                if (! $r instanceof Supplier && ! $r instanceof Customer) {
                    abort(404);
                }
                $this->add('name', 'Tên', $r->name, 'text', true);
                $this->add('phone', 'Điện thoại', $r->phone);
                if ($r instanceof Supplier) {
                    $this->add('address', 'Địa chỉ', $r->address);
                } else {
                    $this->add('is_active', 'Đang hoạt động', (bool) $r->is_active, 'checkbox', true);
                }
                $this->add('note', 'Ghi chú', $r->note);
                break;
            case 'stall_update':
            case 'stall_create':
                if ($r !== null && ! $r instanceof Stall) {
                    abort(404);
                }
                $this->add('code', 'Mã vựa', $r?->code, 'text', true);
                $this->add('name', 'Tên vựa', $r?->name, 'text', true);
                $this->add('shift_mode', 'Ca mỗi ngày', $r->shift_mode->value ?? 'one', 'select', true, ['one' => 'Một ca', 'two' => 'Hai ca']);
                $this->add('note', 'Ghi chú', $r?->note);
                $this->add('bank_bin', 'Ngân hàng', $r?->bank_bin, 'select', false, array_column(Banks::all(), 'short_name', 'bin'));
                $this->add('bank_account_no', 'Số tài khoản', $r?->bank_account_no);
                $this->add('bank_account_name', 'Chủ tài khoản', $r?->bank_account_name);
                break;
            case 'staff_create':case 'staff_update':case 'team_create':case 'team_edit':case 'account_edit':
                if ($current !== null && ! $current instanceof User) {
                    abort(404);
                }
                $this->add('name', 'Họ tên', $current?->name, 'text', true);
                $this->add('phone', 'Điện thoại', $current?->phone, 'text', true);
                if ($tool === 'staff_create') {
                    $this->add('stall_id', 'Vựa', null, 'select', true, $this->stalls());
                }
                if ($tool === 'team_create') {
                    $this->info[] = 'Nhân viên thương lái mới được áp dụng mẫu quyền cho tất cả vựa. Có thể đổi phạm vi trong mục Phân quyền.';
                    $this->add('template', 'Mẫu phân quyền', null, 'select', true, array_map(fn ($t) => $t['label'], CrmAccess::TEMPLATES));
                }
                if ($tool === 'account_edit') {
                    $this->add('current_password', 'Mật khẩu hiện tại nếu đổi số điện thoại', null, 'password');
                }
                if (str_ends_with($tool, '_create')) {
                    $this->add('password', 'Mật khẩu khởi tạo', null, 'password', true);
                }
                break;
            case 'password':case 'staff_password':case 'team_password':
                if ($tool === 'password') {
                    $this->add('current_password', 'Mật khẩu hiện tại', null, 'password', true);
                }
                $this->add('password', 'Mật khẩu mới', null, 'password', true);
                $this->add('password_confirmation', 'Nhập lại mật khẩu mới', null, 'password', true);
                $this->info[] = 'Các phiên đăng nhập khác sẽ cần đăng nhập lại.';
                break;
            case 'team_authorize':
                if (! $r instanceof User) {
                    abort(404);
                }
                $this->add('can_view_cost', 'Xem giá vốn và lợi nhuận', $r->can_view_cost, 'checkbox', true);
                $this->add('stall_scope', 'Phạm vi', $r->stall_scope === 'selected' ? 'selected' : 'all', 'select', true, ['all' => 'Tất cả vựa', 'selected' => 'Chỉ các vựa đã chọn']);
                $this->add('stall_ids', 'Vựa được chọn', $r->scopedStalls()->orderBy('stalls.id')->pluck('stalls.id')->all(), 'multi', false, $this->stalls(true));
                foreach (CrmAccess::normalize($r->crm_permissions ?? [], $r->can_view_cost) as $feature => $level) {
                    $spec = CrmAccess::FEATURES[$feature];
                    $this->add('level_'.$feature, $spec['label'], $level, 'select', true, array_slice(['Không có quyền', 'Chỉ xem', 'Thao tác'], 0, $spec['max'] + 1));
                }
                break;
            case 'expense_add':case 'expense_edit':
                $edit = $r instanceof ReceiptExpense;
                $this->add('kind', 'Loại chi', $edit ? $r->kind : null, 'text', true);
                $this->add('amount', 'Số tiền (đ)', $edit ? $r->amount : null, 'money', true);
                $this->add('note', 'Ghi chú', $edit ? $r->note : null);
                break;
            case 'lot_price':
                if (! $r instanceof Lot) {
                    abort(404);
                }
                $this->add('default_sale_price', 'Giá bán mặc định (đ/'.$r->unit_name.')', $r->default_sale_price, 'money', true);
                $this->fields[0]['units'] = [$r->unit_name, $r->packaging_label];
                $this->info[] = 'Giá mới áp dụng cho đơn tạo sau. Vựa sẽ nhận thông báo khi đổi giá.';
                break;
            case 'adjust_stock':
                if (! $r instanceof Lot) {
                    abort(404);
                }
                $this->add('delta', 'Chênh lệch ('.$r->unit_name.')', null, 'qty', true);
                $this->add('note', 'Lý do điều chỉnh', null, 'text', true);
                $this->fields[0]['units'] = [$r->unit_name, $r->packaging_label];
                $this->info[] = 'Số âm để giảm, số dương để tăng theo quy cách '.$r->packaging_label.'.';
                break;
            case 'payable_paid':
                if (! $r instanceof Receipt) {
                    abort(404);
                }
                $items = [];
                if ($this->lock) {
                    $r->lots()->lockForUpdate()->get();
                }
                foreach (app(PayableService::class)->forReceipt($r) as $item) {
                    if ($item['status'] === 'unpaid') {
                        $items[$item['supplier_id']] = $item['supplier_name'].' · '.number_format($item['amount'], 0, ',', '.').' đ';
                    }
                }
                $this->info[] = 'Chỉ ghi nhận khoản đã thanh toán đủ trong sổ công nợ. Không chuyển tiền từ ngân hàng.';
                $this->info[] = 'Nhà cung cấp có bớt tiền thì đánh dấu ở trang Công nợ nhà cung cấp để sửa số thực trả.';
                $this->add('suppliers', 'Khoản đã thanh toán', [], 'multi', true, $items);
                $this->add('paid_on', 'Ngày trả', MarketTime::today()->toDateString(), 'date', true);
                $this->add('payment_method', 'Hình thức', null, 'select', true, ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản']);
                $this->add('note', 'Ghi chú');
                break;
            case 'payable_unmark':
                $this->add('reason', 'Lý do bỏ đánh dấu', null, 'text', true);
                break;
            case 'read_all':
                $ids = $this->user->unreadNotifications()->reorder('id')->when($this->lock, fn ($q) => $q->lockForUpdate())->pluck('id')->all();
                $this->versions['unread'] = $ids;
                $this->info[] = 'Đánh dấu đã đọc '.count($ids).' thông báo trong hộp thư của bạn.';
                break;
            case 'preferences':
                $this->add('auto', 'Tự mở hướng dẫn khi vào trang mới', (bool) $this->user->tours_auto, 'checkbox', true);
                break;
            case 'settings_edit':
                $labels = ['rollover_time' => 'Giờ chuyển ngày', 'close_remind_time' => 'Nhắc chốt ca', 'close_alert_time' => 'Báo trễ chốt ca', 'night_start_time' => 'Bắt đầu ca tối', 'close_early_minutes' => 'Chốt sớm (phút)', 'morning_remind_time' => 'Nhắc chốt ca sáng', 'morning_alert_time' => 'Báo trễ ca sáng', 'bao_due_days' => 'Hạn về giá (ngày)', 'bao_remind_time' => 'Nhắc về giá', 'media_retention_months' => 'Lưu ảnh và video (tháng)', 'video_max_mb' => 'Giới hạn video (MB)'];
                foreach ($labels as $key => $label) {
                    $this->add($key, $label, MarketSettings::get($key), str_ends_with($key, '_time') ? 'time' : 'number', true);
                }
                break;
            case 'bank_key':case 'bank_disable':
                $this->versions[] = hash('sha256', (string) SepayWebhook::key());
                $this->info[] = $tool === 'bank_key' ? 'Khóa cũ sẽ hết hiệu lực ngay. Sao chép khóa mới sang SePay để tiếp tục nhận giao dịch.' : 'CRM sẽ ngừng nhận giao dịch qua webhook SePay.';
                break;
            case 'ai_settings':case 'ai_disconnect':
                $active = app(ReportAiSettings::class)->current();
                $this->versions[] = hash('sha256', $active['key']);
                if ($tool === 'ai_settings') {
                    $this->add('base_url', 'Base URL', $active['base_url'], 'text', true);
                    $this->add('model', 'Model', $active['model'], 'text', true);
                    $this->add('api_key', 'API key (giữ trống để dùng khóa cũ cùng địa chỉ)', null, 'password');
                    $this->info[] = 'Khi xác nhận, CRM gửi một câu mẫu có thể tính phí và chỉ lưu nếu kết nối thành công.';
                } else {
                    $this->info[] = 'Xóa khóa đã lưu cho '.$active['model'].' tại '.$active['base_url'].'. Các công cụ thủ công vẫn dùng được.';
                }
                break;
        }
        if (in_array($tool, ['password', 'account_edit'], true)) {
            $this->versions[] = [$this->user->phone, $this->user->getAuthPassword()];
        }
    }

    private function receipt(Receipt $r): void
    {
        $tool = $this->tool;
        $edit = in_array($tool, ['receipt_update', 'receipt_send'], true);
        $lines = $r->lines()->with(['product', 'supplier'])->when($this->lock, fn ($q) => $q->lockForUpdate())->get();
        $lots = $r->lots()->when($this->lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('receipt_line_id');
        $this->versions[] = $lines->map(fn ($line) => $line->getAttributes())->all();
        $this->versions[] = $lots->map(fn ($lot) => $lot->getAttributes())->all();
        $labels = $empty = $rows = $units = [];
        $cols = new AssistantFields;
        $prices = ['default_sale_price' => 'Giá bán', 'bao_price' => 'Giá báo'];
        if (CrmAccess::seesCost($this->user)) {
            $prices['cost_price'] = 'Giá vốn';
        }
        if ($edit) {
            $this->add('stall_id', 'Vựa nhận', $r->stall_id, 'select', true, $this->stalls());
            $this->add('receipt_date', 'Ngày nhập', $r->receipt_date->format('Y-m-d'), 'date', true);
            $this->add('note', 'Ghi chú phiếu', $r->note);
            $products = $packs = $refs = [];
            foreach (Product::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $lines->pluck('product_id')))->with('packagings')->orderBy('name')->get() as $p) {
                $products[$p->id] = $p->name.' · '.$p->base_unit;
                foreach ($p->packagings as $pack) {
                    if (! $pack->is_active && ! $lines->contains('packaging_id', $pack->id)) {
                        continue;
                    }
                    $packs[$pack->id] = $pack->label.' · '.$p->name;
                    $refs[$pack->id] = [$p->id, Qty::num($pack->base_qty), $pack->label, $pack->unit_name];
                }
            }
            $suppliers = Supplier::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $lines->pluck('supplier_id')))->orderBy('name')->pluck('name', 'id')->all();
            $cols->add('id', '', null, 'fixed');
            $cols->add('product_id', 'Sản phẩm', null, 'select', true, $products);
            $cols->add('supplier_id', 'Nhà cung cấp', null, 'select', true, $suppliers);
            $cols->add('packaging_id', 'Quy cách', null, 'select', true, $packs);
            $cols->fields[3]['packs'] = $refs;
            $cols->add('unit_base_qty', 'Hệ số', null, 'qty', true);
            $cols->add('expected_qty', 'Số lượng', null, 'qty', true);
            foreach ($prices as $key => $label) {
                $cols->add($key, $label.' (đ)', null, 'money');
            }
            $cols->add('note', 'Ghi chú dòng');
            $this->info[] = $tool === 'receipt_send' ? 'Sau khi xác nhận, vựa sẽ thấy phiếu để nhận hàng.' : ($r->status->value === 'waiting' ? 'Phiếu đang chờ vựa nhận. Vựa sẽ thấy thay đổi.' : 'Phiếu vẫn ở trạng thái nháp.');
        }
        foreach ($lines as $line) {
            $name = $line->product?->name.' · '.$line->supplier?->name.' · '.$line->packaging_label;
            $lot = $lots->get($line->id);
            $units[$line->id] = [$line->unit_name, $line->packaging_label];
            $detail = $name.' · dự kiến '.Qty::num($line->expected_qty).' '.$line->unit_name;
            if ($line->received_qty !== null) {
                $detail .= ' · nhận '.Qty::num($line->received_qty);
            }
            if ($line->received_qty === 0) {
                $empty[$line->id] = $detail;
            }
            if ($edit) {
                $item = $line->only(['id', 'product_id', 'supplier_id', 'packaging_id', 'note']) + ['expected_qty' => Qty::num($line->expected_qty), 'unit_base_qty' => Qty::num($line->unit_base_qty)];
                foreach ($prices as $key => $label) {
                    $item[$key] = $line->$key;
                }
                $rows[] = $item;
            } elseif ($tool === 'receipt_receive') {
                $labels[$line->id] = $detail;
                $rows[] = ['line_id' => $line->id, 'received_qty' => Qty::num($line->expected_qty)];
            } elseif ($tool === 'receipt_prices') {
                if (! $lot) {
                    continue;
                }
                $labels[$line->id] = $detail;
                $item = ['line_id' => $line->id];
                foreach ($prices as $key => $label) {
                    $item[$key] = $lot->$key;
                }
                $rows[] = $item;
            } else {
                if ($tool === 'receipt_complete' && $lot) {
                    foreach ($prices as $key => $label) {
                        $detail .= ' · '.$label.' '.($lot->$key === null ? 'chưa có' : number_format($lot->$key, 0, ',', '.').' đ');
                    }
                }
                $this->info[] = $detail;
            }
        }
        if ($edit) {
            $this->table('lines', 'Dòng hàng', $cols, $rows, 200, 1);
        } elseif ($tool === 'receipt_receive' || $tool === 'receipt_prices') {
            $cols->add('line_id', 'Hàng', null, 'fixed', true, $labels);
            $cols->fields[0]['lineUnits'] = $units;
            if ($tool === 'receipt_receive') {
                $cols->add('received_qty', 'Thực nhận', null, 'qty', true);
                $this->add('note', 'Ghi chú nhận hàng');
                $this->info[] = 'Đã điền số dự kiến. Hãy kiểm lại thực nhận từng dòng trước khi nhập kho.';
            } else {
                foreach ($prices as $key => $label) {
                    $cols->add($key, $label.' (đ)', null, 'money');
                }
            }
            $this->table('lines', 'Dòng hàng', $cols, $rows);
        } elseif ($tool === 'receipt_short') {
            $this->add('delete_line_ids', 'Xóa thêm các dòng không về hàng', [], 'multi', false, $empty);
        } elseif ($tool === 'receipt_remove_line') {
            $this->add('line', 'Dòng cần xóa', null, 'select', true, $empty);
        } elseif ($tool === 'receipt_cancel') {
            $this->add('reason', 'Lý do hủy', null, 'text', $r->status->value === 'waiting');
        } elseif ($tool === 'receipt_complete') {
            $this->info[] = 'Sau khi hoàn tất, không thể sửa giá hoặc điều chỉnh tồn của phiếu.';
        }
    }

    private function shift(Shift $shift): void
    {
        // Ca đã chốt: ghi chú vựa gửi lúc chốt. Ca đang mở: ghi chú vựa đã lưu nháp, chốt thay thì giữ nguyên.
        if ($shift->close_note !== null) {
            $this->info[] = 'Ghi chú của vựa: '.$shift->close_note;
        }
        if ($this->tool === 'shift_confirm') {
            $this->info[] = 'Tiền phải nộp '.number_format($shift->dueAmount(), 0, ',', '.').' đ. Ghi chú nếu số thực nhận khác số này.';
            $this->add('received_amount', 'Thực nhận (đ)', null, 'money', true);
            $this->add('note', 'Ghi chú');

            return;
        }
        if (! $shift->isDue()) {
            $this->info[] = 'Ca này chốt được từ '.MarketTime::local($shift->dueAt())->format('H:i d/m/Y').'.';
        }
        $this->info[] = 'Số kiểm kê đang điền theo sổ. Kiểm lại từng lô và các khoản chi trước khi chốt thay vựa.';
        $lots = Lot::query()->where('stall_id', $shift->stall_id)->where('remaining_qty', '>', 0)->with('product')->orderBy('id')->when($this->lock, fn ($q) => $q->lockForUpdate())->get();
        $labels = $rows = $units = [];
        foreach ($lots as $lot) {
            $qty = Qty::num($lot->remaining_qty);
            $units[$lot->id] = [$lot->product?->base_unit];
            $labels[$lot->id] = $lot->product?->name.' · '.($lot->code ?? 'Lô '.$lot->id).' · '.$lot->product?->base_unit;
            $rows[] = ['lot_id' => $lot->id, 'book_qty' => $qty, 'counted_qty' => $qty, 'note' => null];
        }
        $cols = new AssistantFields;
        $cols->add('lot_id', 'Lô', null, 'fixed', true, $labels);
        $cols->fields[0]['lineUnits'] = $units;
        $cols->add('book_qty', 'Theo sổ', null, 'fixed');
        $cols->add('counted_qty', 'Thực đếm', null, 'qty', true);
        $cols->add('note', 'Ghi chú');
        $this->table('lines', 'Kiểm kê', $cols, $rows);
        $costs = new AssistantFields;
        $kinds = [];
        foreach (ShiftExpenseKind::cases() as $k) {
            $kinds[$k->value] = $k->label();
        }
        $costs->add('kind', 'Khoản chi', null, 'select', true, $kinds);
        $costs->add('name', 'Tên khoản khác');
        $costs->add('amount', 'Số tiền (đ)', null, 'money', true);
        $costs->add('note', 'Ghi chú');
        $draft = [];
        foreach ($shift->expense_draft ?? [] as $expense) {
            $draft[] = array_intersect_key($expense, $costs->defaults) + $costs->defaults;
        }
        $this->table('expenses', 'Khoản chi', $costs, $draft, 50);
    }
}
