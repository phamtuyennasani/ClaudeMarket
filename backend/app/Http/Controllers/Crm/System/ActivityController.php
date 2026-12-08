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
     * Giới hạn nhật ký theo phạm vi sạp và quyền giá vốn. Người bị giới hạn sạp chỉ thấy dòng gắn với sạp của mình,
     * không thấy dòng chung của đầu mối (danh mục, cài đặt, nhân viên đầu mối). Người không có quyền giá vốn
     * không thấy dòng về giá vốn và tiền trả nhà cung cấp.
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

        // Ô lọc theo người: người dùng CRM và nhân viên của các sạp trong phạm vi.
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
