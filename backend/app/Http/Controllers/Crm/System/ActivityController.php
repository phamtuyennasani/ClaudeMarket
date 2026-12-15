<?php

namespace App\Http\Controllers\Crm\System;

use App\Enums\UserRole;
use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** T24 Nhật ký thao tác: ai làm gì, lúc nào, giá trị trước và sau. */
class ActivityController extends CrmController
{
    /**
     * Giới hạn nhật ký theo phạm vi vựa và quyền giá vốn. Người bị giới hạn vựa chỉ thấy dòng gắn với vựa của mình,
     * không thấy dòng chung của thương lái (danh mục, cài đặt, nhân viên thương lái). Người không có quyền giá vốn
     * không thấy dòng về giá vốn và tiền trả nhà cung cấp. Ngoài thương lái, không ai thấy dòng về tài khoản
     * thương lái và cài đặt.
     *
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    public static function visible(Builder $query, User $user): Builder
    {
        CrmAccess::scope($query, $user);

        if (! CrmAccess::seesCost($user)) {
            $query->where('action', 'not like', 'payable.%')->where('action', 'not like', '%cost_price%');
        }

        if (! $user->isOwner()) {
            // Tài khoản, quyền của nhân viên thương lái và cài đặt chung là trang riêng của thương lái;
            // các dòng đó còn ghi số điện thoại đăng nhập.
            $query->where('action', 'not like', 'team.%')
                ->where('action', 'not like', 'settings.%')
                // Sửa thông tin tài khoản ghi số điện thoại cũ và mới: chỉ thấy dòng của chính mình.
                ->where(fn ($b) => $b->where('action', '!=', 'auth.profile_updated')->orWhere('user_id', $user->id));

            // Dòng về nhân viên vựa ghi số điện thoại: cần quyền xem danh mục Nhân viên vựa.
            if (! CrmAccess::canView($user, 'cat_staff')) {
                $query->where('action', 'not like', 'staff.%');
            }
        }

        return $query;
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $userId = $request->integer('user_id');
        $group = $request->string('group')->toString();
        $code = $request->string('q')->trim()->toString();

        $query = self::visible(ActivityLog::query(), $user)
            ->when($code !== '', fn ($b) => $b->where('target', 'like', '%'.$code.'%'))
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($userId > 0, fn ($b) => $b->where('user_id', $userId))
            ->when(isset(CrmPresent::ACTIVITY_GROUPS[$group]), fn ($b) => $b->where('action', 'like', $group.'.%'));

        $page = $this->betweenDays($query, $request, 'created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 50))
            ->withQueryString();

        // Ô lọc theo người: người dùng CRM và nhân viên của các vựa trong phạm vi.
        $people = User::query()
            ->where(fn ($b) => $b
                ->whereIn('role', [UserRole::Admin, UserRole::WholesaleStaff])
                ->orWhere(fn ($s) => CrmAccess::scope($s->where('role', UserRole::StallStaff), $user)))
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return Inertia::render('crm/activity/Index', [
            'logs' => ['data' => CrmPresent::activities($page->items()), 'meta' => Present::meta($page)],
            'groups' => collect(CrmPresent::ACTIVITY_GROUPS)->map(fn (string $label, string $key): array => ['value' => $key, 'label' => $label])->values()->all(),
            'people' => $people->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'is_stall_staff' => $u->isStallStaff()])->all(),
            'filters' => $this->filters($request, ['q', 'stall_id', 'user_id', 'group', 'from', 'to']),
        ]);
    }
}
