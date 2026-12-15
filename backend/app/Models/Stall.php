<?php

namespace App\Models;

use App\Enums\ShiftMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stall extends Model
{
    protected $guarded = [];

    protected $attributes = ['shift_mode' => 'one'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'shift_mode' => ShiftMode::class,
            'shift_mode_from' => 'date',
        ];
    }

    /** Số ca của ngày bán $day: trước ngày bắt đầu áp dụng thì vựa vẫn chạy theo chế độ kia. */
    public function shiftModeOn(CarbonImmutable $day): ShiftMode
    {
        $pending = $this->shift_mode_from !== null && $day->toDateString() < $this->shift_mode_from->toDateString();

        return $pending ? $this->shift_mode->other() : $this->shift_mode;
    }

    /** @return HasMany<Lot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }
}
