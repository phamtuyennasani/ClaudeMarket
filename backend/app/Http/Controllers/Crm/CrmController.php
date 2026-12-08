<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Nền cho controller của CRM. Quyền theo chức năng đã được middleware crm.can chặn ở route;
 * ở đây lo phần còn lại: phạm vi sạp, bộ lọc trên thanh địa chỉ và phân trang.
 * Bộ lọc sai định dạng thì bỏ qua thay vì báo lỗi, vì người dùng có thể sửa tay đường dẫn.
 */
abstract class CrmController extends Controller
{
    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    protected function perPage(Request $request, int $default = 30): int
    {
        return min(max($request->integer('per_page', $default), 1), 100);
    }

    /** Sạp đang lọc. Sạp ngoài phạm vi thì dừng với 404, giống như sạp không tồn tại. */
    protected function stallFilter(Request $request): ?int
    {
        $id = $request->integer('stall_id');
        if ($id <= 0) {
            return null;
        }

        CrmAccess::assertStall($this->user($request), $id);

        return $id;
    }

    /** Một ngày dạng năm-tháng-ngày trên thanh địa chỉ, tính theo giờ nghiệp vụ. */
    protected function day(Request $request, string $key): ?CarbonImmutable
    {
        $raw = $request->string($key)->toString();
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse($raw, MarketTime::tz())->startOfDay();
    }

    /**
     * Khoảng ngày của báo cáo. Thiếu thì lấy $defaultDays ngày gần nhất tính tới hôm nay, tối đa một năm.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function range(Request $request, int $defaultDays = 7): array
    {
        $to = $this->day($request, 'to') ?? MarketTime::today();
        $from = $this->day($request, 'from') ?? $to->subDays($defaultDays - 1);

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        return [$from, $to];
    }

    /**
     * Lọc một cột thời gian (lưu theo UTC) theo ngày nghiệp vụ, chỉ khi người dùng có chọn ngày.
     *
     * @template TBuilder of Builder<*>|QueryBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    protected function betweenDays($query, Request $request, string $column)
    {
        $from = $this->day($request, 'from');
        $to = $this->day($request, 'to');

        if ($from !== null) {
            $query->where($column, '>=', $from->utc());
        }
        if ($to !== null) {
            $query->where($column, '<', $to->addDay()->utc());
        }

        return $query;
    }

    /**
     * @template T
     *
     * @param  LengthAwarePaginator<int, T>  $page
     * @param  callable(T): array<string, mixed>  $map
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    protected function paged(LengthAwarePaginator $page, callable $map): array
    {
        return ['data' => array_map($map, $page->items()), 'meta' => Present::meta($page)];
    }

    /**
     * Sản phẩm đang dùng kèm quy cách, cho các ô chọn. $keepIds là sản phẩm đã ngừng nhưng chứng từ đang sửa còn dùng.
     *
     * @param  array<int, int>  $keepIds
     * @return array<int, array<string, mixed>>
     */
    protected function productOptions(array $keepIds = []): array
    {
        return Product::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepIds))
            ->with('packagings')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'base_unit' => $p->base_unit,
                'is_active' => $p->is_active,
                'packagings' => $p->packagings->where('is_active', true)->map(fn (ProductPackaging $k): array => [
                    'id' => $k->id,
                    'label' => $k->label,
                    'unit_name' => $k->unit_name,
                    'base_qty' => Qty::num($k->base_qty),
                ])->values()->all(),
            ])->all();
    }

    /**
     * @param  array<int, int>  $keepIds
     * @return array<int, array{id: int, code: string, name: string, is_active: bool}>
     */
    protected function supplierOptions(array $keepIds = []): array
    {
        return Supplier::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepIds))
            ->orderBy('name')
            ->get()
            ->map(fn (Supplier $s): array => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'is_active' => $s->is_active])
            ->all();
    }

    /**
     * Bộ lọc đang áp dụng, trả lại cho trang để điền sẵn vào các ô lọc.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string|null>
     */
    protected function filters(Request $request, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $request->string($key)->trim()->toString();
            $out[$key] = $value === '' ? null : $value;
        }

        return $out;
    }
}
