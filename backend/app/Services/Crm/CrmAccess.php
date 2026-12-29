<?php

namespace App\Services\Crm;

use App\Models\Stall;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * Quyền trên CRM. Thương lái có mọi quyền. Nhân viên thương lái có một mức cho từng chức năng:
 * 0 không, 1 chỉ xem, 2 được thao tác; kèm quyền riêng xem giá vốn và phạm vi vựa.
 * Mọi kiểm tra đều chạy trên máy chủ, giao diện chỉ ẩn theo.
 */
final class CrmAccess
{
    public const NONE = 0;

    public const VIEW = 1;

    public const ACT = 2;

    /**
     * Danh sách chức năng cấp quyền được. "max" là mức cao nhất, "cost" là cần quyền giá vốn.
     *
     * @var array<string, array{group: string, label: string, desc: string, max: int, cost?: bool}>
     */
    public const FEATURES = [
        'receipts' => ['group' => 'Nhập hàng và kho', 'label' => 'Phiếu nhập hàng', 'desc' => 'Tạo, sửa, hủy phiếu; nhận hàng thay; về giá cho lái thay; xác nhận thiếu hàng; hoàn tất. Xác nhận vựa đã thanh toán chỉ thương lái làm được', 'max' => 2],
        'stock' => ['group' => 'Nhập hàng và kho', 'label' => 'Tồn kho', 'desc' => 'Đổi giá bán mặc định thay vựa', 'max' => 2],
        'adjustments' => ['group' => 'Nhập hàng và kho', 'label' => 'Điều chỉnh tồn', 'desc' => 'Tạo điều chỉnh tồn', 'max' => 2],
        'sales' => ['group' => 'Hoạt động của vựa', 'label' => 'Đơn bán và khách trả hàng', 'desc' => 'Xem đơn và các lần trả hàng. Sửa đơn và ghi khách trả hàng chỉ thương lái làm được', 'max' => 1],
        'shifts' => ['group' => 'Hoạt động của vựa', 'label' => 'Ca và chốt ca', 'desc' => 'Chốt ca thay vựa, nhập hao hụt', 'max' => 2],
        'customers' => ['group' => 'Công nợ', 'label' => 'Khách của vựa', 'desc' => 'Tạo và sửa khách sỉ thay vựa. Thu nợ và điều chỉnh sổ nợ chỉ thương lái làm được', 'max' => 2],
        'payables' => ['group' => 'Công nợ', 'label' => 'Nhà cung cấp', 'desc' => 'Đánh dấu và bỏ đánh dấu đã trả', 'max' => 2, 'cost' => true],
        'expenses' => ['group' => 'Công nợ', 'label' => 'Phiếu chi', 'desc' => 'Tạo, sửa, xóa phiếu chi và ảnh chứng từ', 'max' => 2, 'cost' => true],
        'reports_stall' => ['group' => 'Báo cáo', 'label' => 'Doanh thu vựa, lợi nhuận theo lô, hao hụt', 'desc' => 'Báo cáo chỉ có mức xem', 'max' => 1],
        'reports_hub' => ['group' => 'Báo cáo', 'label' => 'Lợi nhuận thương lái', 'desc' => 'Báo cáo chỉ có mức xem', 'max' => 1, 'cost' => true],
        'cat_stalls' => ['group' => 'Danh mục', 'label' => 'Vựa', 'desc' => 'Thêm, sửa, ngừng vựa', 'max' => 2],
        'cat_staff' => ['group' => 'Danh mục', 'label' => 'Nhân viên vựa', 'desc' => 'Thêm, sửa, khóa, đặt lại mật khẩu', 'max' => 2],
        'cat_products' => ['group' => 'Danh mục', 'label' => 'Sản phẩm', 'desc' => 'Thêm, sửa, ngừng sản phẩm và quy cách', 'max' => 2],
        'cat_suppliers' => ['group' => 'Danh mục', 'label' => 'Nhà cung cấp', 'desc' => 'Thêm, sửa, ngừng nhà cung cấp', 'max' => 2],
        'notifications' => ['group' => 'Hệ thống', 'label' => 'Thông báo', 'desc' => 'Soạn thông báo chung gửi các vựa trong phạm vi', 'max' => 2],
        'activity' => ['group' => 'Hệ thống', 'label' => 'Nhật ký', 'desc' => 'Nhật ký chỉ có mức xem', 'max' => 1],
    ];

    /**
     * Ba mẫu quyền chọn nhanh. Mục không nêu là mức 0.
     *
     * @var array<string, array{label: string, cost: bool, levels: array<string, int>}>
     */
    public const TEMPLATES = [
        'warehouse' => ['label' => 'Thủ kho', 'cost' => false, 'levels' => [
            'receipts' => 2, 'stock' => 2, 'adjustments' => 1, 'sales' => 1, 'shifts' => 1, 'customers' => 1,
            'reports_stall' => 1, 'cat_products' => 1, 'cat_suppliers' => 1,
        ]],
        'accountant' => ['label' => 'Kế toán', 'cost' => true, 'levels' => [
            'receipts' => 2, 'payables' => 2, 'expenses' => 2, 'customers' => 2, 'stock' => 1, 'adjustments' => 1, 'sales' => 1,
            'shifts' => 1, 'reports_stall' => 1, 'reports_hub' => 1, 'cat_suppliers' => 1, 'activity' => 1,
        ]],
        'viewer' => ['label' => 'Chỉ xem', 'cost' => false, 'levels' => [
            'receipts' => 1, 'stock' => 1, 'adjustments' => 1, 'sales' => 1, 'shifts' => 1, 'customers' => 1,
            'reports_stall' => 1, 'cat_products' => 1, 'cat_suppliers' => 1,
        ]],
    ];

    /** Câu báo khi nhân viên thương lái đăng nhập hay đang dùng CRM lúc chức năng này tắt. */
    public const STAFF_OFF = 'Tài khoản nhân viên thương lái đang tạm tắt. Hãy báo thương lái.';

    /** Chức năng Nhân viên thương lái đang bật (MARKET_WHOLESALE_STAFF). Tắt thì chỉ thương lái dùng CRM. */
    public static function staffEnabled(): bool
    {
        return (bool) config('market.wholesale_staff', false);
    }

    public static function level(User $user, string $feature): int
    {
        $def = self::FEATURES[$feature] ?? null;
        if ($def === null || ! $user->is_active || ! $user->usesCrm()) {
            return self::NONE;
        }
        if ($user->isOwner()) {
            return $def['max'];
        }
        if (($def['cost'] ?? false) && ! $user->can_view_cost) {
            return self::NONE;
        }

        return min((int) (($user->crm_permissions ?? [])[$feature] ?? 0), $def['max']);
    }

    public static function canView(User $user, string $feature): bool
    {
        return self::level($user, $feature) >= self::VIEW;
    }

    public static function canAct(User $user, string $feature): bool
    {
        return self::level($user, $feature) >= self::ACT;
    }

    /** Thấy giá vốn và lợi nhuận thương lái. */
    public static function seesCost(User $user): bool
    {
        return $user->isOwner() || ($user->usesCrm() && $user->can_view_cost);
    }

    /** @return array<string, int> */
    public static function levels(User $user): array
    {
        $levels = [];
        foreach (array_keys(self::FEATURES) as $feature) {
            $levels[$feature] = self::level($user, $feature);
        }

        return $levels;
    }

    /**
     * Các vựa trong phạm vi của người dùng. Null nghĩa là mọi vựa, kể cả vựa tạo sau.
     *
     * @return array<int, int>|null
     */
    public static function stallIds(User $user): ?array
    {
        if ($user->isOwner() || $user->stall_scope !== 'selected') {
            return null;
        }

        return $user->scopedStalls()->pluck('stalls.id')->map(fn ($id): int => (int) $id)->all();
    }

    public static function inScope(User $user, int $stallId): bool
    {
        $ids = self::stallIds($user);

        return $ids === null || in_array($stallId, $ids, true);
    }

    /** Dừng với 404 khi vựa nằm ngoài phạm vi, để không lộ là có chứng từ đó. */
    public static function assertStall(User $user, int $stallId): void
    {
        abort_unless(self::inScope($user, $stallId), 404);
    }

    /**
     * Giới hạn một truy vấn theo phạm vi vựa của người dùng.
     *
     * @template TBuilder of Builder|\Illuminate\Database\Query\Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function scope($query, User $user, string $column = 'stall_id')
    {
        $ids = self::stallIds($user);
        if ($ids !== null) {
            $query->whereIn($column, $ids);
        }

        return $query;
    }

    /**
     * Các vựa người dùng được thấy, dùng cho ô lọc và ô chọn vựa.
     *
     * @return array<int, array{id: int, code: string, name: string, is_active: bool}>
     */
    public static function stalls(User $user): array
    {
        $query = Stall::query()->orderBy('code');
        $ids = self::stallIds($user);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get()->map(fn (Stall $s): array => [
            'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'is_active' => $s->is_active,
        ])->all();
    }

    /**
     * Chuẩn hóa bảng quyền gửi lên: bỏ mục lạ, không vượt mức cao nhất,
     * và hạ về 0 các mục cần giá vốn khi quyền giá vốn đang tắt.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, int>
     */
    public static function normalize(array $input, bool $cost): array
    {
        $levels = [];
        foreach (self::FEATURES as $feature => $def) {
            $level = max(0, min((int) ($input[$feature] ?? 0), $def['max']));
            if (($def['cost'] ?? false) && ! $cost) {
                $level = 0;
            }
            $levels[$feature] = $level;
        }

        return $levels;
    }

    /**
     * Mẫu quyền khớp với bảng quyền, hoặc "custom".
     *
     * @param  array<string, mixed>  $levels
     */
    public static function templateOf(array $levels, bool $cost): string
    {
        foreach (self::TEMPLATES as $key => $tpl) {
            if ($tpl['cost'] === $cost && self::normalize($tpl['levels'], $tpl['cost']) === self::normalize($levels, $cost)) {
                return $key;
            }
        }

        return 'custom';
    }

    /** @return array{act: int, view: int, none: int} */
    public static function summary(User $user): array
    {
        $counts = ['act' => 0, 'view' => 0, 'none' => 0];
        foreach (self::levels($user) as $level) {
            $counts[$level >= 2 ? 'act' : ($level === 1 ? 'view' : 'none')]++;
        }

        return $counts;
    }
}
