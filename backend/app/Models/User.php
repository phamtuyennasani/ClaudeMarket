<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Services\Crm\CrmAccess;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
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
 * @property list<string>|null $tours_seen
 * @property bool $tours_auto
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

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
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'crm_permissions' => 'array',
            'can_view_cost' => 'boolean',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'tours_seen' => 'array',
            'tours_auto' => 'boolean',
        ];
    }

    /** @return BelongsTo<Stall, $this> */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /**
     * Các vựa được gán cho nhân viên thương lái khi phạm vi là "selected".
     *
     * @return BelongsToMany<Stall, $this>
     */
    public function scopedStalls(): BelongsToMany
    {
        return $this->belongsToMany(Stall::class, 'crm_user_stalls');
    }

    /** Thương lái: toàn quyền trên CRM. */
    public function isOwner(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** Được đăng nhập CRM: thương lái, hoặc nhân viên thương lái khi chức năng này đang bật (MARKET_WHOLESALE_STAFF). */
    public function usesCrm(): bool
    {
        return $this->isOwner() || ($this->isWholesaleStaff() && CrmAccess::staffEnabled());
    }

    /** Tài khoản nhân viên thương lái, kể cả khi chức năng đang tắt. */
    public function isWholesaleStaff(): bool
    {
        return $this->role === UserRole::WholesaleStaff;
    }

    public function isStallStaff(): bool
    {
        return $this->role === UserRole::StallStaff;
    }
}
