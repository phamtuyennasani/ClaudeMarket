<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property UserRole $role
 * @property int|null $stall_id
 * @property bool $is_active
 * @property array<string, int>|null $crm_permissions
 * @property string|null $permission_template
 * @property bool $can_view_cost
 * @property string $stall_scope
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_device
 * @property Carbon|null $password_changed_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'crm_permissions' => 'array',
            'can_view_cost' => 'boolean',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /**
     * Các sạp được gán cho nhân viên đầu mối khi phạm vi là "selected".
     *
     * @return BelongsToMany<Stall, $this>
     */
    public function scopedStalls(): BelongsToMany
    {
        return $this->belongsToMany(Stall::class, 'crm_user_stalls');
    }

    /** Chủ đầu mối: toàn quyền trên CRM. */
    public function isOwner(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** Được đăng nhập CRM: chủ đầu mối hoặc nhân viên đầu mối. */
    public function usesCrm(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::WholesaleStaff], true);
    }

    public function isStallStaff(): bool
    {
        return $this->role === UserRole::StallStaff;
    }
}
