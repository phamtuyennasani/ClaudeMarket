<?php

namespace App\Services\Crm;

use App\Models\PushInstallation;
use App\Models\User;
use App\Rules\PlainPassword;
use App\Support\VietText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Việc chung khi quản lý tài khoản trên CRM, cho cả nhân viên vựa và nhân viên thương lái:
 * số điện thoại đăng nhập, mật khẩu, và thu hồi phiên khi khóa hoặc đặt lại mật khẩu.
 */
class AccountService
{
    /** @return array<int, mixed> */
    public static function passwordRules(): array
    {
        return ['required', 'string', 'max:100', new PlainPassword, Password::defaults()];
    }

    /**
     * Chuẩn hóa số điện thoại đăng nhập và kiểm chưa ai dùng. Mỗi số chỉ gắn với một tài khoản trên toàn hệ thống.
     * $nameOwner tắt khi người gõ không được quyền biết số đó của ai: câu báo chỉ nói số đã có người dùng.
     */
    public function phone(?string $input, ?int $exceptId = null, bool $nameOwner = true): string
    {
        $phone = VietText::phone($input);
        if ($phone === null || strlen($phone) < 9 || strlen($phone) > 11) {
            throw ValidationException::withMessages(['phone' => 'Số điện thoại cần từ 9 tới 11 chữ số.']);
        }

        $taken = User::query()->where('phone', $phone)->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))->first();
        if ($taken !== null) {
            throw ValidationException::withMessages(['phone' => $nameOwner
                ? 'Số điện thoại này đã gắn với tài khoản '.$taken->name.'.'
                : 'Số điện thoại này đã có trong hệ thống, hãy dùng số khác.']);
        }

        return $phone;
    }

    /** Đặt mật khẩu mới rồi đăng xuất tài khoản khỏi mọi máy. */
    public function setPassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->forceFill(['password' => $password, 'password_changed_at' => now(), 'remember_token' => null])->save();
            $this->revokeAccess($user);
        });
    }

    public function setActive(User $user, bool $active): void
    {
        DB::transaction(function () use ($user, $active): void {
            $user->forceFill(['is_active' => $active])->save();
            if (! $active) {
                $this->revokeAccess($user);
            }
        });
    }

    /**
     * Thu hồi token của app, máy nhận thông báo đẩy và phiên web đang mở của CRM.
     * Xóa remember_token để cookie ghi nhớ đăng nhập hết dùng được.
     */
    public function revokeAccess(User $user): int
    {
        PushInstallation::query()->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => null])->save();

        // Phiên lưu ở cơ sở dữ liệu thì xóa được ngay; kiểu lưu khác thì tài khoản bị khóa vẫn bị
        // EnsureCrmUser đăng xuất ở lần bấm kế tiếp.
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        return $user->tokens()->delete();
    }
}
