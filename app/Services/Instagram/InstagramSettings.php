<?php

namespace App\Services\Instagram;

use App\Models\Setting;

/**
 * Admin paneldan o'zgaradigan Instagram sozlamalari. Panelda saqlanmagani config/instagram.php (.env) dan olinadi.
 * Kalitlar va IG_ENABLED / IG_DRY_RUN faqat .env da: IG_ENABLED=false bo'lsa paneldan yoqib bo'lmaydi.
 */
class InstagramSettings
{
    private const KEY = 'instagram_settings';

    public static function storiesEnabled(): bool
    {
        return (bool) config('instagram.enabled') && (bool) self::get('stories_enabled', true);
    }

    public static function botEnabled(): bool
    {
        return (bool) config('instagram.enabled') && (bool) self::get('bot_enabled', true);
    }

    public static function dailyLimit(): int
    {
        return (int) self::get('daily_limit', config('instagram.stories.daily_limit'));
    }

    /** HH:MM, Toshkent vaqti */
    public static function windowStart(): string
    {
        return (string) self::get('window_start', config('instagram.stories.window_start'));
    }

    public static function windowEnd(): string
    {
        return (string) self::get('window_end', config('instagram.stories.window_end'));
    }

    public static function intervalMinutes(): int
    {
        return max(1, (int) self::get('interval_minutes', config('instagram.stories.interval_minutes')));
    }

    /** @return array{stories_enabled: bool, bot_enabled: bool, daily_limit: int, window_start: string, window_end: string, interval_minutes: int} */
    public static function all(): array
    {
        return [
            'stories_enabled' => (bool) self::get('stories_enabled', true),
            'bot_enabled' => (bool) self::get('bot_enabled', true),
            'daily_limit' => self::dailyLimit(),
            'window_start' => self::windowStart(),
            'window_end' => self::windowEnd(),
            'interval_minutes' => self::intervalMinutes(),
        ];
    }

    public static function save(array $values): void
    {
        Setting::setValue(self::KEY, json_encode([...self::all(), ...$values]));
    }

    private static function get(string $name, mixed $default): mixed
    {
        return json_decode((string) Setting::getValue(self::KEY), true)[$name] ?? $default;
    }
}
