<?php

namespace App\Http\Presenters;

use App\Enums\ReceiptStatus;
use App\Models\ActivityLog;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineMedia;
use App\Models\Stall;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Services\LotStats;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Support\Collection;

/**
 * Dựng dữ liệu cho các trang CRM. Giá vốn và lợi nhuận thương lái chỉ được đưa ra khi nơi gọi
 * truyền $cost bật, tức người xem có quyền giá vốn; mặc định là không đưa.
 */
final class CrmPresent
{
    /** Tên nhóm thao tác ở trang Nhật ký, theo phần đầu của mã thao tác. */
    public const ACTIVITY_GROUPS = [
        'receipt' => 'Phiếu nhập hàng',
        'stock' => 'Tồn kho',
        'lot' => 'Giá bán mặc định',
        'sale' => 'Đơn bán',
        'debt' => 'Công nợ khách',
        'customer' => 'Khách sỉ',
        'shift' => 'Ca và chốt ca',
        'payable' => 'Công nợ nhà cung cấp',
        'expense' => 'Phiếu chi',
        'stall' => 'Vựa',
        'staff' => 'Nhân viên vựa',
        'product' => 'Sản phẩm',
        'supplier' => 'Nhà cung cấp',
        'announcement' => 'Thông báo chung',
        'team' => 'Nhân viên thương lái',
        'settings' => 'Cài đặt',
        'auth' => 'Đăng nhập và mật khẩu',
        'system' => 'Hệ thống',
    ];

    private const ACTIVITY_LABELS = [
        'auth.login' => 'Đăng nhập',
        'auth.password_changed' => 'Đổi mật khẩu',
        'auth.password_reset' => 'Đặt lại mật khẩu thương lái',
        'auth.profile_updated' => 'Sửa thông tin tài khoản',
        'customer.created' => 'Thêm khách sỉ',
        'customer.updated' => 'Sửa khách sỉ',
        'debt.collected' => 'Thu nợ',
        'debt.collected_by_wholesaler' => 'Thương lái thu nợ',
        'debt.adjusted' => 'Điều chỉnh nợ',
        'debt.collection_updated' => 'Sửa phiếu thu nợ',
        'debt.collection_reversed' => 'Đảo phiếu thu nợ',
        'debt.proof_added' => 'Thêm ảnh thanh toán của lần thu nợ',
        'debt.proof_removed' => 'Xóa ảnh thanh toán của lần thu nợ',
        'lot.default_price_changed' => 'Đổi giá bán mặc định',
        'lot.repacked' => 'Phân lại hàng',
        'payable.paid' => 'Đánh dấu đã trả nhà cung cấp',
        'payable.unpaid' => 'Bỏ đánh dấu đã trả',
        'expense.created' => 'Tạo phiếu chi',
        'expense.updated' => 'Sửa phiếu chi',
        'expense.deleted' => 'Xóa phiếu chi',
        'expense.kind_added' => 'Thêm loại chi',
        'receipt.created' => 'Tạo phiếu nhập',
        'receipt.updated' => 'Sửa phiếu nhập',
        'receipt.sent' => 'Gửi phiếu cho vựa',
        'receipt.received' => 'Vựa nhận hàng',
        'receipt.received_on_behalf' => 'Nhận hàng thay vựa',
        'receipt.short_confirmed' => 'Xác nhận phiếu thiếu hàng',
        'receipt.over_receipt_created' => 'Lập phiếu cho phần nhận dư',
        'receipt.over_dismissed' => 'Bỏ qua phần nhận dư',
        'receipt.line_deleted' => 'Xóa dòng không về hàng',
        'receipt.bao_prices_saved' => 'Vựa về giá cho lái',
        'receipt.bao_price_entered' => 'Về giá cho lái',
        'receipt.bao_price_changed' => 'Sửa giá cho lái',
        'receipt.cost_price_entered' => 'Nhập giá vốn',
        'receipt.cost_price_changed' => 'Sửa giá vốn',
        'receipt.default_price_changed' => 'Đổi giá bán mặc định',
        'receipt.expense_added' => 'Thêm chi phí phát sinh phiếu nhập',
        'receipt.expense_updated' => 'Sửa chi phí phát sinh phiếu nhập',
        'receipt.expense_deleted' => 'Xóa chi phí phát sinh phiếu nhập',
        'receipt.completed' => 'Hoàn tất phiếu',
        'receipt.cancelled' => 'Hủy phiếu',
        'receipt.stall_paid' => 'Xác nhận vựa đã thanh toán',
        'receipt.stall_unpaid' => 'Bỏ xác nhận vựa đã thanh toán',
        'sale.created' => 'Tạo đơn bán',
        'sale.updated' => 'Sửa đơn bán',
        'sale.returned' => 'Khách trả hàng',
        'sale.proof_added' => 'Thêm ảnh thanh toán của đơn',
        'sale.proof_removed' => 'Xóa ảnh thanh toán của đơn',
        'shift.closed' => 'Chốt ca',
        'shift.closed_on_behalf' => 'Chốt ca thay vựa',
        'shift.confirmed' => 'Xác nhận ca',
        'stock.adjusted' => 'Điều chỉnh tồn',
        'stall.created' => 'Thêm vựa',
        'stall.updated' => 'Sửa vựa',
        'stall.shift_mode_changed' => 'Đổi số ca mỗi ngày',
        'stall.stopped' => 'Ngừng vựa',
        'stall.reopened' => 'Mở lại vựa',
        'staff.created' => 'Thêm nhân viên vựa',
        'staff.updated' => 'Sửa nhân viên vựa',
        'staff.password_reset' => 'Đặt lại mật khẩu nhân viên vựa',
        'staff.locked' => 'Khóa nhân viên vựa',
        'staff.unlocked' => 'Mở khóa nhân viên vựa',
        'product.created' => 'Thêm sản phẩm',
        'product.updated' => 'Sửa sản phẩm',
        'product.stopped' => 'Ngừng sản phẩm',
        'product.reopened' => 'Mở lại sản phẩm',
        'product.deleted' => 'Xóa sản phẩm',
        'supplier.created' => 'Thêm nhà cung cấp',
        'supplier.updated' => 'Sửa nhà cung cấp',
        'supplier.stopped' => 'Ngừng nhà cung cấp',
        'supplier.reopened' => 'Mở lại nhà cung cấp',
        'announcement.sent' => 'Gửi thông báo chung',
        'system.data_cleared' => 'Xóa dữ liệu chạy thử',
        'team.created' => 'Thêm nhân viên thương lái',
        'team.updated' => 'Sửa nhân viên thương lái',
        'team.password_reset' => 'Đặt lại mật khẩu nhân viên thương lái',
        'team.locked' => 'Khóa nhân viên thương lái',
        'team.unlocked' => 'Mở khóa nhân viên thương lái',
        'team.permissions_changed' => 'Đổi quyền nhân viên thương lái',
        'settings.updated' => 'Sửa cài đặt',
        'settings.sepay_key' => 'Đổi khóa webhook SePay',
    ];

    /** @return array{id: int, code: string, name: string}|null */
    public static function stallRef(?Stall $stall): ?array
    {
        return $stall === null ? null : ['id' => $stall->id, 'code' => $stall->code, 'name' => $stall->name];
    }

    /**
     * Một dòng ở danh sách phiếu. Cần nạp sẵn stall, creator, parent, stallPaidConfirmer, lines.supplier và lots.
     * Số dòng đã có giá vốn và lợi nhuận thương lái chỉ trả khi người xem có quyền giá vốn.
     *
     * @return array<string, mixed>
     */
    public static function receiptRow(Receipt $receipt, bool $cost = false): array
    {
        $baoMissing = $receipt->status->isPricing() ? $receipt->lots->whereNull('bao_price')->count() : 0;
        $prices = [
            'lots_count' => $receipt->lots->count(),
            'bao_done_count' => $receipt->lots->whereNotNull('bao_price')->count(),
        ];

        if ($cost) {
            // Lợi nhuận thương lái của phiếu chỉ có khi mọi lô đủ cả giá cho lái và giá vốn.
            $profit = 0;
            foreach ($receipt->lots as $lot) {
                $bao = PayableService::lotValue($lot, $lot->bao_price);
                $value = PayableService::lotValue($lot, $lot->cost_price);
                if ($bao === null || $value === null) {
                    $profit = null;
                    break;
                }
                $profit += $bao - $value;
            }

            $prices['cost_done_count'] = $receipt->lots->whereNotNull('cost_price')->count();
            $prices['hub_profit'] = $receipt->lots->isEmpty() ? null : $profit;
        }

        return [
            ...$prices,
            'id' => $receipt->id,
            'code' => $receipt->code,
            'status' => $receipt->status->value,
            'status_label' => $receipt->status->crmLabel(),
            'stall' => self::stallRef($receipt->stall),
            'receipt_date' => $receipt->receipt_date->format('Y-m-d'),
            'note' => $receipt->note,
            'lines_count' => $receipt->lines->count(),
            'short_lines_count' => $receipt->lines
                ->filter(fn (ReceiptLine $l): bool => $l->received_qty !== null && $l->received_qty < $l->expected_qty)->count(),
            // Số dòng nhận dư còn chờ thương lái xử lý; lớn hơn 0 thì phiếu hiện nhãn "Nhận dư hàng".
            'over_lines_count' => $receipt->lines->filter(fn (ReceiptLine $l): bool => $l->isOverPending())->count(),
            // Phiếu gốc, chỉ có ở phiếu lập cho phần nhận dư.
            'parent' => self::receiptRef($receipt->parent),
            'suppliers' => $receipt->lines->map(fn (ReceiptLine $l): ?string => $l->supplier?->name)->filter()->unique()->values()->all(),
            'created_by' => $receipt->creator?->name,
            'sent_at' => MarketTime::iso($receipt->sent_at),
            'received_at' => MarketTime::iso($receipt->received_at),
            'received_on_behalf' => $receipt->received_on_behalf,
            'bao_price_due_at' => MarketTime::iso($receipt->bao_price_due_at),
            'bao_missing_count' => $baoMissing,
            'bao_price_overdue' => $baoMissing > 0 && $receipt->bao_price_due_at !== null && $receipt->bao_price_due_at->isPast(),
            // Vựa trả tiền lấy hàng: đủ giá cho lái mới xác nhận được, và chỉ là dấu xác nhận của thương lái.
            'stall_payable' => $receipt->hasAllBaoPrices(),
            'stall_due_amount' => $receipt->stallDueAmount(),
            'stall_paid_at' => MarketTime::iso($receipt->stall_paid_at),
            'stall_paid_by' => $receipt->stallPaidConfirmer?->name,
        ];
    }

    /** @return array{id: int, code: string}|null */
    private static function receiptRef(?Receipt $receipt): ?array
    {
        return $receipt === null ? null : ['id' => $receipt->id, 'code' => $receipt->code];
    }

    /**
     * Chi tiết phiếu. Cần nạp sẵn stall, creator, receiver, canceller, parent, stallPaidConfirmer, lots và các quan hệ
     * product, supplier, media, overReceipt, overResolver của lines.
     *
     * @param  array<int, array{sold_base_qty: int, sold_amount: int, spoiled_base_qty?: int}>  $stats  Số đã bán của từng lô.
     * @param  array<int, int>  $paidSupplierIds  Nhà cung cấp đã được đánh dấu trả trên phiếu này.
     * @return array<string, mixed>
     */
    public static function receiptDetail(Receipt $receipt, bool $cost, array $stats = [], array $paidSupplierIds = []): array
    {
        $lots = $receipt->lots->keyBy('receipt_line_id');
        $lotStats = app(LotStats::class);
        $hubProfit = 0;
        $missingPrices = 0;

        $lines = $receipt->lines->map(function (ReceiptLine $line) use ($lots, $stats, $cost, $lotStats, $paidSupplierIds, &$hubProfit, &$missingPrices): array {
            /** @var Lot|null $lot */
            $lot = $lots->get($line->id);
            $short = $line->received_qty === null ? null : max($line->expected_qty - $line->received_qty, 0);

            $row = [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'product_name' => $line->product->name,
                'base_unit' => $line->product->base_unit,
                'supplier_id' => $line->supplier_id,
                'supplier_name' => $line->supplier?->name,
                'packaging' => [
                    'id' => $line->packaging_id,
                    'label' => $line->packaging_label,
                    'unit_name' => $line->unit_name,
                    'base_qty' => Qty::num($line->unit_base_qty),
                ],
                'expected_qty' => Qty::num($line->expected_qty),
                'received_qty' => Qty::num($line->received_qty),
                'short_qty' => Qty::num($short),
                // Phần vựa báo nhận nhiều hơn phiếu, chưa vào kho của phiếu này; 0 là không dư.
                'over_qty' => Qty::num((int) $line->over_qty),
                'over_pending' => $line->isOverPending(),
                'over_receipt' => self::receiptRef($line->overReceipt),
                'over_resolved_at' => MarketTime::iso($line->over_resolved_at),
                'over_resolved_by' => $line->overResolver?->name,
                'note' => $line->note,
                'stall_note' => $line->stall_note,
                'default_sale_price' => $lot === null ? $line->default_sale_price : $lot->default_sale_price,
                'bao_price' => $lot === null ? $line->bao_price : $lot->bao_price,
                'media' => $line->media->map(fn (ReceiptLineMedia $m): array => self::media($m))->all(),
                'lot' => null,
            ];

            if ($cost) {
                $row['cost_price'] = $lot === null ? $line->cost_price : $lot->cost_price;
                $row['payable_paid'] = $line->supplier_id !== null && in_array($line->supplier_id, $paidSupplierIds, true);
            }

            if ($lot !== null) {
                $sold = $lotStats->summarize($lot, $stats[$lot->id] ?? ['sold_base_qty' => 0, 'sold_amount' => 0]);
                $row['lot'] = [
                    'id' => $lot->id,
                    'code' => $lot->code,
                    'net_received_units' => Qty::num(Qty::toUnits($lot->netReceivedQty(), $lot->unit_base_qty)),
                    'adjusted_units' => Qty::num(Qty::toUnits(abs($lot->adjusted_qty), $lot->unit_base_qty) * ($lot->adjusted_qty < 0 ? -1 : 1)),
                    'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
                    'sold_units' => $sold['sold_units'],
                    'sold_amount' => $sold['sold_amount'],
                    'avg_sale_price' => $sold['avg_sale_price'],
                    'stall_profit' => $sold['profit'],
                ];

                if ($cost) {
                    $bao = PayableService::lotValue($lot, $lot->bao_price);
                    $value = PayableService::lotValue($lot, $lot->cost_price);
                    $row['lot']['cost_value'] = $value;
                    $row['lot']['hub_profit'] = $bao === null || $value === null ? null : $bao - $value;

                    if ($row['lot']['hub_profit'] === null) {
                        $missingPrices++;
                    } else {
                        $hubProfit += $row['lot']['hub_profit'];
                    }
                }
            }

            return $row;
        })->values()->all();

        $data = [
            ...self::receiptRow($receipt),
            'revision' => $receipt->revision,
            'created_at' => MarketTime::iso($receipt->created_at),
            'received_by' => $receipt->receiver?->name,
            'receive_note' => $receipt->receive_note,
            'short_confirmed_at' => MarketTime::iso($receipt->short_confirmed_at),
            'completed_at' => MarketTime::iso($receipt->completed_at),
            'cancelled_at' => MarketTime::iso($receipt->cancelled_at),
            'cancelled_by' => $receipt->canceller?->name,
            'cancel_reason' => $receipt->cancel_reason,
            'lines' => $lines,
        ];

        if ($cost && $receipt->status->isReceived()) {
            // Lợi nhuận thương lái chỉ cộng lô đủ giá cho lái và giá vốn; dòng thiếu giá không coi là 0.
            $data['hub_profit'] = ['profit' => $missingPrices === count($receipt->lots) ? null : $hubProfit, 'missing_prices' => $missingPrices];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function media(ReceiptLineMedia $media): array
    {
        return [
            'id' => $media->id,
            'type' => $media->type,
            'mime' => $media->mime,
            'size' => $media->size,
            'original_name' => $media->original_name,
            'url' => route('crm.receipt-media.show', ['media' => $media->id]),
        ];
    }

    /**
     * Một lô ở trang Tồn kho và các báo cáo. Cần nạp sẵn product, stall, supplier, receipt.
     *
     * @param  array{sold_base_qty: int, sold_amount: int, spoiled_base_qty?: int}|null  $stat
     * @return array<string, mixed>
     */
    public static function lot(Lot $lot, bool $cost, ?array $stat = null): array
    {
        $data = [
            ...Present::lot($lot),
            'code' => $lot->code,
            'stall' => self::stallRef($lot->stall),
            'supplier_id' => $lot->supplier_id,
            'supplier_name' => $lot->supplier?->name,
            'receipt_status' => $lot->receipt?->status->value,
            'adjusted_qty' => Qty::num($lot->adjusted_qty),
            // Tổng các lần điều chỉnh chỉ đổi tồn, không nằm trong số thực nhận.
            'stock_only_qty' => Qty::num($lot->stock_only_qty),
            'net_received_qty' => Qty::num($lot->netReceivedQty()),
        ];

        if ($stat !== null) {
            $sold = app(LotStats::class)->summarize($lot, $stat);
            $data += [
                'sold_qty' => $sold['sold_base_qty'],
                'sold_units' => $sold['sold_units'],
                'sold_amount' => $sold['sold_amount'],
                'avg_sale_price' => $sold['avg_sale_price'],
                'stall_profit' => $sold['profit'],
                'shrink_qty' => Qty::num($lot->shrinkQty($stat['sold_base_qty'])),
                // Phần hao hụt bỏ khi phân lại hàng: tiền của nó đã trừ vào lợi nhuận vựa.
                'spoiled_qty' => $sold['spoiled_qty'],
            ];
        }

        if ($cost) {
            $bao = PayableService::lotValue($lot, $lot->bao_price);
            $value = PayableService::lotValue($lot, $lot->cost_price);
            $data['cost_price'] = $lot->cost_price;
            $data['hub_profit'] = $bao === null || $value === null ? null : $bao - $value;
        }

        return $data;
    }

    /** Dòng nhật ký có lộ giá vốn hay tiền trả nhà cung cấp: chỉ người có quyền giá vốn mới được xem. */
    public static function activityNeedsCost(ActivityLog $log): bool
    {
        return str_starts_with($log->action, 'payable.')
            || str_contains($log->action, 'cost_price')
            || in_array($log->properties['kind'] ?? null, ['cost', 'expense'], true);
    }

    /**
     * @param  Collection<int, User>  $users  Người thao tác, khóa theo id.
     * @param  Collection<int, Stall>  $stalls  Vựa, khóa theo id.
     * @return array<string, mixed>
     */
    public static function activity(ActivityLog $log, Collection $users, Collection $stalls): array
    {
        $user = $log->user_id === null ? null : $users->get($log->user_id);
        $group = explode('.', $log->action)[0];

        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => self::ACTIVITY_LABELS[$log->action] ?? (self::ACTIVITY_GROUPS[$group] ?? $log->action),
            'group' => $group,
            'kind' => $log->properties['kind'] ?? null,
            'text' => $log->properties['text'] ?? null,
            'user' => $user === null ? null : ['id' => $user->id, 'name' => $user->name, 'is_stall_staff' => $user->isStallStaff()],
            'stall' => $log->stall_id === null ? null : self::stallRef($stalls->get($log->stall_id)),
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'target' => $log->target,
            'before' => $log->before_text,
            'after' => $log->after_text,
            'created_at' => MarketTime::iso($log->created_at),
        ];
    }

    /**
     * Dựng nhiều dòng nhật ký một lượt, nạp người và vựa bằng hai truy vấn.
     *
     * @param  iterable<int, ActivityLog>  $logs
     * @return array<int, array<string, mixed>>
     */
    public static function activities(iterable $logs): array
    {
        $logs = collect($logs);
        $users = User::query()->whereIn('id', $logs->pluck('user_id')->filter()->unique())->get()->keyBy('id');
        $stalls = Stall::query()->whereIn('id', $logs->pluck('stall_id')->filter()->unique())->get()->keyBy('id');

        return $logs->map(fn (ActivityLog $log): array => self::activity($log, $users, $stalls))->values()->all();
    }

    /**
     * Tài khoản ở các trang Nhân viên vựa và Nhân viên thương lái. Không bao giờ kèm mật khẩu hay token.
     *
     * @return array<string, mixed>
     */
    public static function account(User $user): array
    {
        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => VietText::initials($user->name),
            'phone' => $user->phone,
            'role' => $user->role->value,
            'is_active' => $user->is_active,
            'last_login_at' => MarketTime::iso($user->last_login_at),
            'last_login_device' => $user->last_login_device,
            'password_changed_at' => MarketTime::iso($user->password_changed_at),
            'created_at' => MarketTime::iso($user->created_at),
        ];

        if ($user->isStallStaff()) {
            $data['stall'] = self::stallRef($user->relationLoaded('stall') ? $user->stall : null);
        }

        if ($user->usesCrm()) {
            $template = $user->isOwner() ? 'owner' : ($user->permission_template ?? 'custom');
            $data += [
                'is_owner' => $user->isOwner(),
                'template' => $template,
                'template_label' => $user->isOwner() ? 'Thương lái' : (CrmAccess::TEMPLATES[$template]['label'] ?? 'Tùy chỉnh'),
                'can_view_cost' => CrmAccess::seesCost($user),
                'stall_scope' => $user->isOwner() ? 'all' : $user->stall_scope,
                'stall_ids' => CrmAccess::stallIds($user),
                'summary' => CrmAccess::summary($user),
            ];
        }

        return $data;
    }

    /**
     * Trạng thái phiếu kèm tên hiển thị, dùng cho các thẻ lọc.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function receiptStatuses(): array
    {
        return array_map(
            fn (ReceiptStatus $s): array => ['value' => $s->value, 'label' => $s->crmLabel()],
            ReceiptStatus::cases(),
        );
    }
}
