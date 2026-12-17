<?php

namespace App\Http\Controllers\Crm\System;

use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Services\Activity;
use App\Services\Crm\OpenAiToolClient;
use App\Services\Crm\ReportAiSettings;
use App\Support\MarketSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** T25 Cài đặt. Cả trang chỉ dành cho thương lái. H17 Đổi mật khẩu nằm ở AccountController, ai dùng CRM cũng đổi được của mình. */
class SettingsController extends CrmController
{
    private const TIME = ['required', 'date_format:H:i'];

    public function show(Request $request, ReportAiSettings $ai): Response
    {
        return Inertia::render('crm/settings/Index', [
            'settings' => self::present(MarketSettings::all()),
            'defaults' => self::present(MarketSettings::DEFAULTS),
            'account' => CrmPresent::account($this->user($request)),
            'reportAi' => config('market.report_assistant') ? $ai->status() : null,
        ]);
    }

    public function ai(Request $request, ReportAiSettings $settings, OpenAiToolClient $client): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        abort_unless($request->isJson() && $request->expectsJson(), 406);
        $input = $request->validate([
            'base_url' => ['required', 'string', 'max:500'],
            'model' => ['required', 'string', 'max:150', 'regex:/^[^\s\x00-\x1F]+$/u'],
            'api_key' => ['nullable', 'string', 'max:4096'],
            'save' => ['required', 'boolean'],
        ]);
        $candidate = $settings->candidate($input['base_url'], $input['model'], $input['api_key'] ?? null);
        $client->test($this->user($request), $candidate);
        if ($input['save']) {
            $settings->save($candidate);
        }

        return response()->json($settings->status())->header('Cache-Control', 'private, no-store');
    }

    public function disconnectAi(ReportAiSettings $settings): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $settings->disconnect();

        return response()->json($settings->status())->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): RedirectResponse
    {
        // Trang cài đặt bản cũ chưa có các ô của vựa 2 ca: thiếu ô nào thì giữ giá trị đang dùng.
        $request->mergeIfMissing(self::present(array_intersect_key(MarketSettings::all(), array_flip(
            ['night_start_time', 'close_early_minutes', 'morning_remind_time', 'morning_alert_time'],
        ))));

        $data = $request->validate([
            'rollover_time' => self::TIME,
            'close_remind_time' => self::TIME,
            'close_alert_time' => [...self::TIME, 'after_or_equal:close_remind_time'],
            'night_start_time' => [...self::TIME, 'after:rollover_time'],
            'close_early_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'morning_remind_time' => [...self::TIME, 'after_or_equal:night_start_time'],
            'morning_alert_time' => [...self::TIME, 'after_or_equal:morning_remind_time'],
            'bao_due_days' => ['required', 'integer', 'min:1', 'max:30'],
            'bao_remind_time' => self::TIME,
            'media_retention_months' => ['required', 'integer', 'min:1', 'max:24'],
            'video_max_mb' => ['required', 'integer', 'min:10', 'max:1000'],
        ], [
            'close_alert_time.after_or_equal' => 'Giờ báo vựa chưa chốt ca phải bằng hoặc sau giờ nhắc chốt ca.',
            'night_start_time.after' => 'Giờ bắt đầu ca tối phải sau giờ chuyển ngày.',
            'morning_remind_time.after_or_equal' => 'Giờ nhắc chốt ca sáng phải bằng hoặc sau giờ bắt đầu ca tối.',
            'morning_alert_time.after_or_equal' => 'Giờ báo ca sáng chưa chốt phải bằng hoặc sau giờ nhắc chốt ca sáng.',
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
