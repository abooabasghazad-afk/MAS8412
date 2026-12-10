<?php

namespace App\Support;

/**
 * حالت‌های اتاق و پیش‌فرض‌های هر حالت.
 * همهٔ حالت‌ها در یک اسکیمای موجود ذخیره می‌شوند تا سازگاری عقب‌رو حفظ شود.
 */
class RoomModes
{
    public const DEBATE = 'debate';
    public const ELECTION = 'election';
    public const PRESENTATION = 'presentation';
    public const CLASSROOM = 'class';
    public const BRAINSTORMING = 'brainstorming';
    public const CUSTOM = 'custom';

    public const ALL = [
        self::DEBATE,
        self::ELECTION,
        self::PRESENTATION,
        self::CLASSROOM,
        self::BRAINSTORMING,
        self::CUSTOM,
    ];

    /**
     * پیش‌فرض‌های هر حالت. کلیدها توسط سرویس‌ها و فرانت‌اند خوانده می‌شوند.
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $mode): array
    {
        return match ($mode) {
            self::DEBATE => [
                'timer_enabled' => true,
                'rebuttal_enabled' => true,
                'rebuttal_seconds' => 120,
                'teams' => ['موافق', 'مخالف'],
                'voting_enabled' => false,
                'questions_enabled' => false,
                'attendance_enabled' => false,
                'screen_share' => false,
            ],
            self::ELECTION => [
                'timer_enabled' => true,
                'rebuttal_enabled' => false,
                'rebuttal_seconds' => 0,
                'teams' => [],
                'voting_enabled' => true,
                'questions_enabled' => false,
                'attendance_enabled' => false,
                'screen_share' => false,
            ],
            self::PRESENTATION => [
                'timer_enabled' => true,
                'rebuttal_enabled' => false,
                'rebuttal_seconds' => 0,
                'teams' => [],
                'voting_enabled' => false,
                'questions_enabled' => false,
                'attendance_enabled' => false,
                'screen_share' => true,
            ],
            self::CLASSROOM => [
                'timer_enabled' => true,
                'rebuttal_enabled' => false,
                'rebuttal_seconds' => 0,
                'teams' => [],
                'voting_enabled' => false,
                'questions_enabled' => true,
                'attendance_enabled' => true,
                'screen_share' => false,
            ],
            self::BRAINSTORMING => [
                'timer_enabled' => false,
                'rebuttal_enabled' => false,
                'rebuttal_seconds' => 0,
                'teams' => [],
                'voting_enabled' => false,
                'questions_enabled' => true,
                'attendance_enabled' => false,
                'screen_share' => false,
            ],
            default => [
                'timer_enabled' => true,
                'rebuttal_enabled' => false,
                'rebuttal_seconds' => 0,
                'teams' => [],
                'voting_enabled' => false,
                'questions_enabled' => false,
                'attendance_enabled' => false,
                'screen_share' => false,
            ],
        };
    }

    public static function isValid(string $mode): bool
    {
        return in_array($mode, self::ALL, true);
    }

    /**
     * ادغام تنظیمات ارسالی کاربر با پیش‌فرض‌های حالت؛ فقط کلیدهای شناخته‌شده و از نوع درست.
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>
     */
    public static function normalizeConfig(string $mode, ?array $config): array
    {
        $merged = self::defaults($mode);
        if (! is_array($config)) {
            return $merged;
        }
        foreach ($merged as $key => $default) {
            if (! array_key_exists($key, $config)) {
                continue;
            }
            $value = $config[$key];
            if (is_bool($default)) {
                $merged[$key] = (bool) $value;
            } elseif (is_int($default)) {
                $merged[$key] = max(0, min(86400, (int) $value));
            } elseif (is_array($default)) {
                $clean = [];
                foreach ((array) $value as $team) {
                    $team = trim((string) $team);
                    if ($team !== '' && mb_strlen($team) <= 64) {
                        $clean[] = $team;
                    }
                    if (count($clean) >= 8) {
                        break;
                    }
                }
                $merged[$key] = $clean;
            }
        }

        return $merged;
    }

    public static function ensureScreenShare(string $mode, array $config, bool $requested): bool
    {
        if ($mode === self::PRESENTATION) {
            return true;
        }

        return $requested && (bool) ($config['screen_share'] ?? false);
    }

    /** @return list<string> */
    public static function featureList(string $mode): array
    {
        $features = [];
        $config = self::defaults($mode);
        foreach ($config as $key => $value) {
            if ($value === true) {
                $features[] = $key;
            }
        }

        return $features;
    }
}
