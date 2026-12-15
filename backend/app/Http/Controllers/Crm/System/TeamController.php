<?php

namespace App\Http\Controllers\Crm\System;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Models\Stall;
use App\Models\User;
use App\Services\Activity;
use App\Services\Crm\AccountService;
use App\Services\Crm\CrmAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T26 Nhân viên thương lái (H19 thêm, H20 đặt lại mật khẩu, H21 khóa) và T27 Phân quyền.
 * Chỉ thương lái dùng. Tài khoản thương lái không sửa, không khóa và không đổi quyền ở đây.
 */
class TeamController extends CrmController
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): Response
    {
        $members = User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::WholesaleStaff])
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [UserRole::Admin->value])
            ->orderBy('name')
            ->get();

        return Inertia::render('crm/team/Index', [
            'members' => $members->map(fn (User $u): array => CrmPresent::account($u))->all(),
            'templates' => self::templates(),
        ]);
    }

    /** H19 Thêm nhân viên thương lái theo một mẫu quyền, rồi sang trang Phân quyền để chỉnh chi tiết. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => AccountService::passwordRules(),
            'template' => ['required', Rule::in(array_keys(CrmAccess::TEMPLATES))],
        ]);
        $template = CrmAccess::TEMPLATES[$data['template']];

        $member = new User;
        $member->forceFill([
            'name' => self::name($data['name']),
            'phone' => $this->accounts->phone($data['phone']),
            'password' => $data['password'],
            'role' => UserRole::WholesaleStaff,
            'is_active' => true,
            'permission_template' => $data['template'],
            'crm_permissions' => CrmAccess::normalize($template['levels'], $template['cost']),
            'can_view_cost' => $template['cost'],
            'stall_scope' => 'all',
        ])->save();

        Activity::log(null, $this->user($request), 'team.created', $member, [], $member->name.', '.$member->phone, null, $template['label']);

        return redirect()->route('crm.team.permissions.edit', $member)
            ->with('success', 'Đã thêm '.$member->name.' theo mẫu '.$template['label'].'. Kiểm lại quyền và phạm vi vựa.');
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $this->target($member);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $before = $member->name.', '.$member->phone;
        $member->forceFill([
            'name' => self::name($data['name']),
            'phone' => $this->accounts->phone($data['phone'], $member->id),
        ])->save();

        Activity::log(null, $this->user($request), 'team.updated', $member, [], $member->name, $before, $member->name.', '.$member->phone);

        return back()->with('success', 'Đã lưu '.$member->name.'.');
    }

    /** H20 Đặt lại mật khẩu: nhân viên bị đăng xuất và đăng nhập lại bằng mật khẩu mới. */
    public function password(Request $request, User $member): RedirectResponse
    {
        $this->target($member);
        $data = $request->validate(['password' => AccountService::passwordRules()]);

        $this->accounts->setPassword($member, $data['password']);
        Activity::log(null, $this->user($request), 'team.password_reset', $member, [], $member->name);

        return back()->with('success', 'Đã đặt lại mật khẩu cho '.$member->name.'.');
    }

    /** H21 Khóa nhân viên thương lái: bị đăng xuất khỏi CRM ở lần bấm kế tiếp. */
    public function lock(Request $request, User $member): RedirectResponse
    {
        return $this->setActive($request, $member, false);
    }

    public function unlock(Request $request, User $member): RedirectResponse
    {
        return $this->setActive($request, $member, true);
    }

    /** T27 Phân quyền: ba mức cho từng chức năng, mẫu quyền, phạm vi vựa, công tắc giá vốn. */
    public function permissions(Request $request, User $member): Response
    {
        $this->target($member);

        $features = [];
        foreach (CrmAccess::FEATURES as $key => $def) {
            $features[] = ['key' => $key, 'group' => $def['group'], 'label' => $def['label'], 'desc' => $def['desc'], 'max' => $def['max'], 'needs_cost' => (bool) ($def['cost'] ?? false)];
        }

        return Inertia::render('crm/team/Permissions', [
            'member' => CrmPresent::account($member),
            'levels' => CrmAccess::normalize($member->crm_permissions ?? [], $member->can_view_cost),
            'can_view_cost' => $member->can_view_cost,
            'stall_scope' => $member->stall_scope === 'selected' ? 'selected' : 'all',
            'stall_ids' => $member->scopedStalls()->pluck('stalls.id')->map(fn ($id): int => (int) $id)->all(),
            'features' => $features,
            'templates' => self::templates(),
            'stalls' => Stall::query()->orderBy('code')->get()
                ->map(fn (Stall $s): array => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'is_active' => $s->is_active])->all(),
        ]);
    }

    public function updatePermissions(Request $request, User $member): RedirectResponse
    {
        $this->target($member);

        /** @var array{levels: array<string, mixed>, can_view_cost: bool, stall_scope: string, stall_ids?: array<int, int>|null} $data */
        $data = $request->validate([
            'levels' => ['required', 'array', 'max:100'],
            'levels.*' => ['integer', 'min:0', 'max:2'],
            'can_view_cost' => ['required', 'boolean'],
            'stall_scope' => ['required', Rule::in(['all', 'selected'])],
            'stall_ids' => ['exclude_unless:stall_scope,selected', 'required', 'array', 'min:1', 'max:500'],
            'stall_ids.*' => ['integer', 'distinct', Rule::exists('stalls', 'id')],
        ], [
            'stall_ids.required' => 'Chọn ít nhất một vựa, hoặc đổi phạm vi về Tất cả vựa.',
        ]);

        $cost = (bool) $data['can_view_cost'];
        $levels = CrmAccess::normalize($data['levels'], $cost);
        $template = CrmAccess::templateOf($levels, $cost);
        $before = CrmAccess::summary($member);

        DB::transaction(function () use ($member, $levels, $template, $cost, $data): void {
            $member->forceFill([
                'crm_permissions' => $levels,
                'permission_template' => $template,
                'can_view_cost' => $cost,
                'stall_scope' => $data['stall_scope'],
            ])->save();
            $member->scopedStalls()->sync($data['stall_scope'] === 'selected' ? ($data['stall_ids'] ?? []) : []);
        });

        $after = CrmAccess::summary($member->refresh());
        $text = fn (array $s): string => sprintf('%d mục thao tác, %d mục xem', $s['act'], $s['view']);
        Activity::log(null, $this->user($request), 'team.permissions_changed', $member, [
            'template' => $template, 'can_view_cost' => $cost, 'stall_scope' => $data['stall_scope'],
        ], $member->name, $text($before), $text($after));

        return back()->with('success', 'Đã lưu quyền của '.$member->name.'.');
    }

    private function setActive(Request $request, User $member, bool $active): RedirectResponse
    {
        $this->target($member);

        if ($member->is_active !== $active) {
            $this->accounts->setActive($member, $active);
            Activity::log(null, $this->user($request), $active ? 'team.unlocked' : 'team.locked', $member, [], $member->name,
                $active ? 'Đã khóa' : 'Đang hoạt động', $active ? 'Đang hoạt động' : 'Đã khóa');
        }

        return back()->with('success', ($active ? 'Đã mở khóa ' : 'Đã khóa ').$member->name.'.');
    }

    /** Chỉ nhân viên thương lái mới là đối tượng ở trang này; tài khoản thương lái được bảo vệ. */
    private function target(User $member): void
    {
        if ($member->isOwner()) {
            throw DomainException::forbidden('Tài khoản thương lái không sửa, không khóa và không đổi quyền ở đây.', 'OWNER_PROTECTED');
        }

        abort_unless($member->role === UserRole::WholesaleStaff, 404);
    }

    /** @return array<int, array{key: string, label: string, can_view_cost: bool, levels: array<string, int>}> */
    private static function templates(): array
    {
        $out = [];
        foreach (CrmAccess::TEMPLATES as $key => $tpl) {
            $out[] = ['key' => $key, 'label' => $tpl['label'], 'can_view_cost' => $tpl['cost'], 'levels' => CrmAccess::normalize($tpl['levels'], $tpl['cost'])];
        }

        return $out;
    }

    private static function name(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
