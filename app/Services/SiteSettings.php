<?php

namespace App\Services;

use App\Exceptions\ValidationAppError;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Mas;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

/**
 * تنظیمات سراسری قابل ویرایش از داشبورد مدیر.
 * مقادیر تنظیم‌نشده به config/mas.php (متغیرهای محیطی MAS_*) برمی‌گردند.
 * قبل از اجرای مایگریشن‌ها هم به‌صورت امن مقادیر پیش‌فرض برمی‌گرداند.
 */
class SiteSettings
{
    /** @var \WeakMap<\Illuminate\Foundation\Application, array<string, mixed>>|null */
    private static ?\WeakMap $cacheByApp = null;

    public const KEYS = [
        'registration_enabled' => 'bool',
        'default_locale' => 'locale',
        'announcement_text' => 'text',
        'announcement_level' => 'level',
        'maintenance_notice' => 'text',
        'support_enabled' => 'bool',
        'support_welcome_message' => 'text',
        'default_max_rooms_per_user' => 'nullable_int',
        'default_max_user_storage_mb' => 'nullable_int',
        'default_max_room_storage_mb' => 'nullable_int',
        'default_max_room_capacity' => 'nullable_int',
        'max_upload_mb' => 'nullable_int',
    ];

    public static function flushCache(): void
    {
        self::$cacheByApp = null;
    }

    /** @return array<string, mixed> */
    public function allStored(): array
    {
        $app = app();
        self::$cacheByApp ??= new \WeakMap;
        if (isset(self::$cacheByApp[$app])) {
            return self::$cacheByApp[$app];
        }
        try {
            if (! Schema::hasTable('site_settings')) {
                return self::$cacheByApp[$app] = [];
            }
            $rows = SiteSetting::query()->get(['key', 'value']);
            $out = [];
            foreach ($rows as $row) {
                if (! isset(self::KEYS[$row->key])) {
                    continue;
                }
                $out[$row->key] = self::decode(self::KEYS[$row->key], $row->value);
            }

            return self::$cacheByApp[$app] = $out;
        } catch (QueryException) {
            return self::$cacheByApp[$app] = [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $stored = $this->allStored();

        return array_key_exists($key, $stored) ? $stored[$key] : $default;
    }

    public function registrationEnabled(): bool
    {
        return (bool) $this->get('registration_enabled', true);
    }

    public function supportEnabled(): bool
    {
        return (bool) $this->get('support_enabled', true);
    }

    public function defaultLocale(): string
    {
        return Mas::normalizeLocale((string) $this->get('default_locale', 'fa'));
    }

    /** @param array<string, mixed> $input */
    public function update(array $input, ?User $actor = null, string $ip = ''): array
    {
        $clean = [];
        foreach ($input as $key => $value) {
            if (! isset(self::KEYS[$key])) {
                continue;
            }
            $clean[$key] = $this->validateValue($key, self::KEYS[$key], $value);
        }
        if ($clean === []) {
            throw new ValidationAppError('هیچ تنظیم معتبری برای ذخیره ارسال نشده است.');
        }

        $now = Mas::nowMs();
        foreach ($clean as $key => $value) {
            SiteSetting::query()->updateOrInsert(
                ['key' => $key],
                [
                    'value' => self::encode(self::KEYS[$key], $value),
                    'updated_at_ms' => $now,
                    'updated_by' => $actor?->id,
                ],
            );
        }
        self::flushCache();

        if ($actor) {
            AuditLogger::log(
                'admin_site_settings_updated',
                actorUserId: $actor->id,
                actorUsername: $actor->username,
                severity: 'warning',
                targetType: 'site_settings',
                detail: ['keys' => array_keys($clean)],
                ip: $ip,
            );
        }

        return $this->adminPayload();
    }

    private function validateValue(string $key, string $type, mixed $value): mixed
    {
        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
                ?? throw new ValidationAppError("مقدار تنظیم {$key} باید بولین باشد."),
            'locale' => in_array($value, Mas::SUPPORTED_LOCALES, true)
                ? $value
                : throw new ValidationAppError('زبان پیش‌فرض سایت معتبر نیست.'),
            'level' => in_array($value, ['info', 'warning', 'success'], true)
                ? $value
                : throw new ValidationAppError('سطح اطلاعیه معتبر نیست.'),
            'text' => $this->validateText($key, $value),
            'nullable_int' => $this->validateNullableInt($key, $value),
            default => $value,
        };
    }

    private function validateText(string $key, mixed $value): string
    {
        $text = Mas::normalizeText(is_scalar($value) ? (string) $value : '', 'fa');
        if (mb_strlen($text) > 2000) {
            throw new ValidationAppError("متن تنظیم {$key} نمی‌تواند بیش از ۲۰۰۰ نویسه باشد.");
        }

        return $text;
    }

    private function validateNullableInt(string $key, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            throw new ValidationAppError("مقدار تنظیم {$key} باید عدد صحیح باشد.");
        }
        $int = (int) $value;
        [$min, $max] = match ($key) {
            'default_max_room_capacity' => [1, 1000],
            'default_max_rooms_per_user' => [1, 10000],
            'max_upload_mb' => [1, max(1, (int) config('mas.max_upload_mb', 50))],
            default => [1, 1048576],
        };
        if ($int < $min || $int > $max) {
            throw new ValidationAppError("مقدار تنظیم {$key} باید بین {$min} تا {$max} باشد.");
        }

        return $int;
    }

    private static function encode(string $type, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'bool' => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    private static function decode(string $type, ?string $raw): mixed
    {
        if ($raw === null) {
            return $type === 'bool' ? null : null;
        }

        return match ($type) {
            'bool' => $raw === '1' || $raw === 'true',
            'nullable_int' => (int) $raw,
            default => $raw,
        };
    }

    /** نمای کامل برای پنل مدیر (شامل مقدار مؤثر و اینکه آیا از env می‌آید یا پنل). */
    public function adminPayload(): array
    {
        $stored = $this->allStored();
        $mas = config('mas');
        $defaults = [
            'registration_enabled' => true,
            'default_locale' => 'fa',
            'announcement_text' => '',
            'announcement_level' => 'info',
            'maintenance_notice' => '',
            'support_enabled' => true,
            'support_welcome_message' => '',
            'default_max_rooms_per_user' => (int) ($mas['max_rooms_per_user'] ?? 50),
            'default_max_user_storage_mb' => (int) ($mas['max_user_storage_mb'] ?? 10240),
            'default_max_room_storage_mb' => (int) ($mas['max_room_storage_mb'] ?? 2048),
            'default_max_room_capacity' => (int) ($mas['max_room_capacity'] ?? 100),
            'max_upload_mb' => (int) ($mas['max_upload_mb'] ?? 50),
        ];
        $effective = [];
        $overridden = [];
        foreach ($defaults as $key => $fallback) {
            $hasOverride = array_key_exists($key, $stored) && $stored[$key] !== null;
            $effective[$key] = $hasOverride ? $stored[$key] : $fallback;
            $overridden[$key] = $hasOverride;
        }

        return [
            'values' => $stored,
            'effective' => $effective,
            'overridden' => $overridden,
            'env_defaults' => $defaults,
        ];
    }
}
