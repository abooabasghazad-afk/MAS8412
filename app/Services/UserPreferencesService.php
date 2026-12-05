<?php

namespace App\Services;

use App\Exceptions\ValidationAppError;
use App\Models\User;
use App\Support\Mas;

/**
 * اعتبارسنجی و ادغام امن تنظیمات حرفه‌ای کاربر و مقادیر پیش‌فرض ساخت اتاق.
 * فقط کلیدهای شناخته‌شده پذیرفته می‌شوند.
 */
class UserPreferencesService
{
    public const THEMES = ['dark', 'light', 'system'];

    public const FONT_SCALES = ['small', 'normal', 'large'];

    public const NUMBER_FORMATS = ['persian', 'latin', 'arabic'];

    /** @return array<string, mixed> */
    public static function defaultPreferences(): array
    {
        return [
            'notifications' => [
                'sound' => true,
                'vibrate' => true,
                'browser' => false,
                'warning_seconds' => 30,
                'volume' => 70,
            ],
            'timer_display' => [
                'show_tenths' => false,
                'show_next_speaker' => true,
                'compact_list' => false,
                'mirror_digits' => false,
            ],
            'support' => [
                'sound_on_reply' => true,
                'show_badge' => true,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function defaultRoomTemplate(): array
    {
        return [
            'room_mode' => 'custom',
            'capacity' => 10,
            'timing_mode' => 'global',
            'global_seconds' => 300,
            'order_mode' => 'manual',
            'recording_enabled' => false,
            'live_files_enabled' => false,
            'speaker_mode_enabled' => false,
            'speaker_uploads_enabled' => false,
            'public_enabled' => false,
            'screen_share_enabled' => true,
            'speaker_screen_share_enabled' => true,
        ];
    }

    public static function effectivePreferences(?User $user): array
    {
        $stored = $user && is_array($user->preferences) ? $user->preferences : [];

        return self::sanitizePreferences($stored);
    }

    public static function effectiveRoomTemplate(?User $user): array
    {
        $stored = $user && is_array($user->default_room_settings) ? $user->default_room_settings : [];

        return self::sanitizeRoomTemplate($stored);
    }

    /** @param array<string, mixed> $input */
    public static function sanitizePreferences(array $input, ?array $base = null): array
    {
        $merged = array_replace_recursive(self::defaultPreferences(), $base ?? [], $input);
        $out = self::defaultPreferences();

        foreach (['sound', 'vibrate', 'browser'] as $k) {
            $out['notifications'][$k] = (bool) ($merged['notifications'][$k] ?? $out['notifications'][$k]);
        }
        $warn = (int) ($merged['notifications']['warning_seconds'] ?? 30);
        if ($warn < 0 || $warn > 600) {
            throw new ValidationAppError('زمان هشدار باقی‌مانده باید بین ۰ تا ۶۰۰ ثانیه باشد.');
        }
        $out['notifications']['warning_seconds'] = $warn;
        $out['notifications']['volume'] = max(0, min(100, (int) ($merged['notifications']['volume'] ?? 70)));

        foreach (['show_tenths', 'show_next_speaker', 'compact_list', 'mirror_digits'] as $k) {
            $out['timer_display'][$k] = (bool) ($merged['timer_display'][$k] ?? $out['timer_display'][$k]);
        }
        foreach (['sound_on_reply', 'show_badge'] as $k) {
            $out['support'][$k] = (bool) ($merged['support'][$k] ?? $out['support'][$k]);
        }

        return $out;
    }

    /** @param array<string, mixed> $input */
    public static function sanitizeRoomTemplate(array $input, ?array $base = null): array
    {
        $merged = array_merge(self::defaultRoomTemplate(), $base ?? [], $input);
        $out = self::defaultRoomTemplate();

        $out['room_mode'] = RoomModeService::normalizeMode((string) ($merged['room_mode'] ?? 'custom'));
        $out['capacity'] = (int) ($merged['capacity'] ?? 10);
        if ($out['capacity'] < 1 || $out['capacity'] > 1000) {
            throw new ValidationAppError('ظرفیت پیش‌فرض اتاق باید بین ۱ تا ۱۰۰۰ باشد.');
        }
        $out['timing_mode'] = in_array($merged['timing_mode'] ?? '', ['global', 'individual'], true)
            ? $merged['timing_mode']
            : 'global';
        $out['global_seconds'] = (int) ($merged['global_seconds'] ?? 300);
        if ($out['global_seconds'] < 10 || $out['global_seconds'] > 86400) {
            throw new ValidationAppError('زمان پیش‌فرض سخنرانی باید بین ۱۰ تا ۸۶۴۰۰ ثانیه باشد.');
        }
        $out['order_mode'] = in_array($merged['order_mode'] ?? '', ['manual', 'alpha', 'age'], true)
            ? $merged['order_mode']
            : 'manual';
        foreach ([
            'recording_enabled', 'live_files_enabled', 'speaker_mode_enabled',
            'speaker_uploads_enabled', 'public_enabled', 'screen_share_enabled', 'speaker_screen_share_enabled',
        ] as $k) {
            $out[$k] = (bool) ($merged[$k] ?? $out[$k]);
        }

        return $out;
    }

    /** خلاصهٔ خوانا از مرورگر و سیستم‌عامل برای فهرست دستگاه‌های واردشده. */
    public static function describeUserAgent(string $ua): array
    {
        $browser = 'Unknown';
        if (preg_match('/Edg(?:e|A|iOS)?\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Edge '.$m[1];
        } elseif (preg_match('/(?:OPR|Opera)\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Opera '.$m[1];
        } elseif (preg_match('/(?:Chrome|CriOS)\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Chrome '.$m[1];
        } elseif (preg_match('/(?:Firefox|FxiOS)\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Firefox '.$m[1];
        } elseif (preg_match('/Version\/([\d.]+).*Safari/i', $ua, $m)) {
            $browser = 'Safari '.$m[1];
        }
        $parts = explode('.', $browser);
        if (count($parts) > 2) {
            $browser = $parts[0].'.'.$parts[1];
        }

        $os = match (true) {
            stripos($ua, 'Windows') !== false => 'Windows',
            stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false => 'iOS / iPadOS',
            stripos($ua, 'Android') !== false => 'Android',
            stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false => 'macOS',
            stripos($ua, 'Linux') !== false => 'Linux',
            default => 'Other',
        };
        $isMobile = (bool) preg_match('/Mobi|Android|iPhone/i', $ua);

        return [
            'browser' => $browser,
            'os' => $os,
            'device' => $isMobile ? 'mobile' : 'desktop',
        ];
    }
}
