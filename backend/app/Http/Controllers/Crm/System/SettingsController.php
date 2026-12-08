<?php

namespace App\Http\Controllers\Crm\System;

use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Rules\PlainPassword;
use App\Services\Activity;
use App\Support\MarketSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** T25 Cài đặt và H17 Đổi mật khẩu Admin. Cả trang chỉ dành cho chủ đầu mối. */
class SettingsController extends CrmController
{
    private const TIME = ['required', 'date_format:H:i'];

    public function show(Request $request): Response
    {
        return Inertia::render('crm/settings/Index', [
            'settings' => self::present(MarketSettings::all()),
            'defaults' => self::present(MarketSettings::DEFAULTS),
            'account' => CrmPresent::account($this->user($request)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rollover_time' => self::TIME,
            'close_remind_time' => self::TIME,
            'close_alert_time' => [...self::TIME, 'after_or_equal:close_remind_time'],
            'bao_due_days' => ['required', 'integer', 'min:1', 'max:30'],
            'bao_remind_time' => self::TIME,
            'media_retention_months' => ['required', 'integer', 'min:1', 'max:24'],
            'video_max_mb' => ['required', 'integer', 'min:10', 'max:1000'],
        ], [
            'close_alert_time.after_or_equal' => 'Giờ báo sạp chưa chốt ca phải bằng hoặc sau giờ nhắc chốt ca.',
        ]);

        $before = MarketSettings::all();
        $changed = array_filter($data, fn ($value, string $key): bool => (string) $value !== $before[$key], ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            return back()->with('success', 'Cài đặt không có gì thay đổi.');
        }

        MarketSettings::put($changed);

        $labels = trans('validation.attributes');
        foreach ($changed as $key => $value) {
            Activity::log(null, $this->user($request), 'settings.updated', null, ['key' => $key],
                is_array($labels) ? ($labels[$key] ?? $key) : $key, $before[$key], (string) $value);
        }

        return back()->with('success', 'Đã lưu cài đặt.');
    }

    /** H17 Đổi mật khẩu của chính chủ đầu mối. Phiên đang dùng được giữ lại. */
    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'max:100', 'confirmed', 'different:current_password', new PlainPassword, Password::min(8)],
        ], [
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);

        $user = $this->user($request);
        $user->forceFill(['password' => $data['password'], 'password_changed_at' => now(), 'remember_token' => null])->save();

        // Giữ phiên hiện tại hợp lệ sau khi mật khẩu đổi.
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        Activity::log(null, $user, 'auth.password_changed', $user, [], $user->name);

        return back()->with('success', 'Đã đổi mật khẩu.');
    }

    /**
     * Giờ để nguyên dạng chuỗi, các số ngày, tháng, MB đổi sang số nguyên cho ô nhập.
     *
     * @param  array<string, string>  $values
     * @return array<string, string|int>
     */
    private static function present(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $out[$key] = str_ends_with($key, '_time') ? $value : (int) $value;
        }

        return $out;
    }
}
