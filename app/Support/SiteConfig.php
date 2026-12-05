<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * تنظیمات سایت که مدیر از داخل پنل تغییر می‌دهد و روی config/mas.php سوار می‌شود.
 * مقادیر در جدول site_settings ذخیره می‌شوند تا با آپدیت‌ها از دست نروند.
 */
class SiteConfig
{
    /** کلیدهایی که مدیر مجاز است از پنل تغییر دهد. */
    public const EDITABLE = [
        'registration_enabled' => 'true',
        'max_rooms_per_user' => '50',
        'min_room_capacity' => '1',
        'max_room_capacity' => '100',
        'max_upload_mb' => '50',
        'max_room_storage_mb' => '2048',
        'max_user_storage_mb' => '10240',
        'max_room_name_length' => '160',
        'max_description_length' => '4000',
        'max_recording_minutes' => '180',
        'api_max_per_minute' => '600',
        'support_enabled' => 'true',
        'default_language' => 'fa',
    ];

    /** کلیدهایی که باید عددی صحیح مثبت باشند. */
    private const INTEGER_KEYS = [
        'max_rooms_per_user',
        'min_room_capacity',
        'max_room_capacity',
        'max_upload_mb',
        'max_room_storage_mb',
        'max_user_storage_mb',
        'max_room_name_length',
        'max_description_length',
        'max_recording_minutes',
        'api_max_per_minute',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $values = self::EDITABLE;
        try {
            foreach (SiteSetting::query()->get() as $row) {
                if (array_key_exists($row->setting_key, $values)) {
                    $values[$row->setting_key] = (string) $row->setting_value;
                }
            }
        } catch (\Throwable) {
            // پیش از اجرای مهاجرت یا در دسترس نبودن DB، پیش‌فرض‌ها برگردانده می‌شوند.
        }
        self::$cache = $values;

        return $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (! array_key_exists($key, $all)) {
            return $default;
        }
        $value = $all[$key];
        if (in_array($key, self::INTEGER_KEYS, true)) {
            return (int) $value;
        }
        if ($value === 'true' || $value === 'false') {
            return $value === 'true';
        }

        return $value;
    }

    /** @param array<string, mixed> $values */
    public static function set(array $values): void
    {
        $now = Mas::nowMs();
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::EDITABLE)) {
                continue;
            }
            if (in_array($key, self::INTEGER_KEYS, true)) {
                $value = (string) max(0, (int) $value);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } else {
                $value = (string) $value;
            }
            SiteSetting::query()->updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value, 'updated_at_ms' => $now],
            );
        }
        self::$cache = null;
    }

    public static function registrationEnabled(): bool
    {
        return (bool) self::get('registration_enabled', true);
    }

    public static function supportEnabled(): bool
    {
        return (bool) self::get('support_enabled', true);
    }
}
