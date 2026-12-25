<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Cài đặt chung của thương lái, thương lái sửa trên CRM. Chưa sửa thì dùng giá trị mặc định.
 */
final class MarketSettings
{
    /** @var array<string, string> */
    public const DEFAULTS = [
        // Vựa 2 ca: ca sáng bắt đầu, ca tối kết thúc ở giờ này. Vựa 1 ca lấy ngày lịch lúc mở ca, không theo giờ này.
        'rollover_time' => '06:00',
        'close_remind_time' => '07:00',
        'close_alert_time' => '09:00',
        // Vựa bán 2 ca mỗi ngày: ca sáng từ giờ chuyển ngày tới giờ này, ca tối từ giờ này tới giờ chuyển ngày hôm sau.
        'night_start_time' => '18:00',
        // Ca sáng, ca tối chốt được sớm hơn giờ kết thúc bấy nhiêu phút, để bàn giao cho ca sau.
        'close_early_minutes' => '30',
        // Ca sáng nhắc và báo trong ngày; ca tối và ca cả ngày dùng hai giờ close_* của hôm sau.
        'morning_remind_time' => '18:30',
        'morning_alert_time' => '20:00',
        'bao_due_days' => '2',
        'bao_remind_time' => '07:00',
        'media_retention_months' => '2',
        'video_max_mb' => '200',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$cache === null) {
            /** @var array<string, string> $stored */
            $stored = Setting::query()->pluck('value', 'key')->all();
            self::$cache = array_merge(
                self::DEFAULTS,
                ['bao_due_days' => (string) config('market.bao_price_due_days', 2)],
                array_intersect_key($stored, self::DEFAULTS),
            );
        }

        return self::$cache;
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    /** Giờ dạng "HH:MM" đổi ra số phút tính từ nửa đêm. */
    public static function minutes(string $key): int
    {
        [$h, $m] = array_map('intval', explode(':', self::get($key).':0'));

        return $h * 60 + $m;
    }

    /** @param  array<string, string|int>  $values */
    public static function put(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
