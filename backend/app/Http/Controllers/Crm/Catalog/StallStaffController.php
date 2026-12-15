<?php

namespace App\Http\Controllers\Crm\Catalog;

use App\Enums\UserRole;
use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Models\Stall;
use App\Models\User;
use App\Services\Activity;
use App\Services\Crm\AccountService;
use App\Services\Crm\CrmAccess;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T20 Nhân viên vựa: H02 thêm và sửa, H03 đặt lại mật khẩu, H16 khóa, mở khóa.
 * Mỗi nhân viên thuộc đúng một vựa và không chuyển vựa; cần đổi thì khóa tài khoản cũ, tạo tài khoản mới.
 */
class StallStaffController extends CrmController
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $raw = $request->string('q')->toString();
        $q = VietText::fold($raw);
        $digits = VietText::phone($raw);
        $status = $request->string('status')->toString();

        $page = CrmAccess::scope(User::query()->where('role', UserRole::StallStaff), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($status === 'active', fn ($b) => $b->where('is_active', true))
            ->when($status === 'locked', fn ($b) => $b->where('is_active', false))
            ->with('stall')
            ->withCount('tokens')
            ->orderBy('stall_id')
            ->orderBy('name')
            ->get()
            // Tên có dấu nên lọc sau khi bỏ dấu; số nhân viên của một thương lái đủ nhỏ để lọc trong PHP.
            ->filter(fn (User $u): bool => $q === ''
                || str_contains(VietText::fold($u->name), $q)
                || ($digits !== null && str_contains((string) $u->phone, $digits)))
            ->values();

        return Inertia::render('crm/catalog/Staff', [
            'staff' => $page->map(fn (User $u): array => CrmPresent::account($u) + ['devices_count' => (int) $u->getAttribute('tokens_count')])->all(),
            'filters' => $this->filters($request, ['q', 'stall_id', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->user($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'stall_id' => ['required', 'integer'],
            'password' => AccountService::passwordRules(),
        ]);

        $stall = Stall::query()->findOrFail((int) $data['stall_id']);
        CrmAccess::assertStall($actor, $stall->id);
        if (! $stall->is_active) {
            throw ValidationException::withMessages(['stall_id' => 'Vựa này đã ngừng, không thêm nhân viên được.']);
        }

        $staff = new User;
        $staff->forceFill([
            'name' => self::name($data['name']),
            // Chỉ thương lái được biết số đã có là của tài khoản nào.
            'phone' => $this->accounts->phone($data['phone'], null, $actor->isOwner()),
            'password' => $data['password'],
            'role' => UserRole::StallStaff,
            'stall_id' => $stall->id,
            'is_active' => true,
        ])->save();

        Activity::log($stall->id, $actor, 'staff.created', $staff, [], $staff->name.', '.$staff->phone);

        return back()->with('success', 'Đã thêm nhân viên '.$staff->name.' cho '.$stall->name.'.');
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $actor = $this->target($request, $staff);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $before = $staff->name.', '.$staff->phone;
        $staff->forceFill([
            'name' => self::name($data['name']),
            'phone' => $this->accounts->phone($data['phone'], $staff->id, $actor->isOwner()),
        ])->save();

        Activity::log($staff->stall_id, $actor, 'staff.updated', $staff, [], $staff->name, $before, $staff->name.', '.$staff->phone);

        return back()->with('success', 'Đã lưu nhân viên '.$staff->name.'.');
    }

    /** H03 Đặt lại mật khẩu: nhân viên bị đăng xuất khỏi mọi máy và đăng nhập lại bằng mật khẩu mới. */
    public function password(Request $request, User $staff): RedirectResponse
    {
        $actor = $this->target($request, $staff);
        $data = $request->validate(['password' => AccountService::passwordRules()]);

        $this->accounts->setPassword($staff, $data['password']);
        Activity::log($staff->stall_id, $actor, 'staff.password_reset', $staff, [], $staff->name);

        return back()->with('success', 'Đã đặt lại mật khẩu cho '.$staff->name.'. Nhân viên cần đăng nhập lại.');
    }

    /** H16 Khóa nhân viên: bị đăng xuất ngay, chứng từ đã làm vẫn giữ nguyên tên người làm. */
    public function lock(Request $request, User $staff): RedirectResponse
    {
        return $this->setActive($request, $staff, false);
    }

    public function unlock(Request $request, User $staff): RedirectResponse
    {
        return $this->setActive($request, $staff, true);
    }

    private function setActive(Request $request, User $staff, bool $active): RedirectResponse
    {
        $actor = $this->target($request, $staff);

        if ($staff->is_active !== $active) {
            $this->accounts->setActive($staff, $active);
            Activity::log($staff->stall_id, $actor, $active ? 'staff.unlocked' : 'staff.locked', $staff, [], $staff->name,
                $active ? 'Đã khóa' : 'Đang hoạt động', $active ? 'Đang hoạt động' : 'Đã khóa');
        }

        return back()->with('success', ($active ? 'Đã mở khóa ' : 'Đã khóa ').$staff->name.'.');
    }

    /** Chỉ thao tác trên nhân viên vựa thuộc vựa trong phạm vi; trường hợp khác coi như không tồn tại. */
    private function target(Request $request, User $staff): User
    {
        $actor = $this->user($request);
        abort_unless($staff->isStallStaff() && $staff->stall_id !== null, 404);
        CrmAccess::assertStall($actor, $staff->stall_id);

        return $actor;
    }

    private static function name(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
