<?php

namespace App\Services;

use App\Exceptions\ValidationAppError;
use App\Models\Room;
use App\Models\Speaker;
use App\Support\Mas;

/**
 * پیش‌تنظیم‌ها و قواعد حالت‌های اتاق:
 * custom (شخصی)، debate (مناظره)، election (انتخابات)، presentation (ارائه)،
 * classroom (کلاس)، brainstorming (هم‌اندیشی).
 *
 * انتخاب هر حالت فقط مقادیر پیش‌فرض و قابلیت‌های مرتبط را آماده می‌کند؛ مالک
 * اتاق می‌تواند جزئیات قابل تنظیم را در همان حالت تغییر دهد.
 */
class RoomModeService
{
    public const MODES = ['custom', 'debate', 'election', 'presentation', 'classroom', 'brainstorming'];

    public const PHASES = ['main', 'rebuttal', 'qa'];

    /** @return array<string, array<string, mixed>> */
    public static function presets(): array
    {
        return [
            'custom' => [
                'room_defaults' => [],
                'mode_defaults' => self::baseModeDefaults(),
                'capabilities' => ['phases' => [], 'sides' => false, 'slogan' => false],
            ],
            'debate' => [
                'room_defaults' => [
                    'timing_mode' => 'global',
                    'order_mode' => 'manual',
                    'global_seconds' => 240,
                    'public_enabled' => true,
                    'speaker_mode_enabled' => true,
                    'live_files_enabled' => true,
                    'screen_share_enabled' => true,
                ],
                'mode_defaults' => array_merge(self::baseModeDefaults(), [
                    'alternating_sides' => true,
                    'side_a_label' => '',
                    'side_b_label' => '',
                    'rebuttal_enabled' => true,
                    'rebuttal_seconds' => 120,
                ]),
                'capabilities' => ['phases' => ['rebuttal'], 'sides' => true, 'slogan' => false],
            ],
            'election' => [
                'room_defaults' => [
                    'timing_mode' => 'global',
                    'order_mode' => 'manual',
                    'global_seconds' => 180,
                    'public_enabled' => true,
                    'live_files_enabled' => true,
                    'screen_share_enabled' => true,
                ],
                'mode_defaults' => array_merge(self::baseModeDefaults(), [
                    'equal_time' => true,
                    'qa_enabled' => true,
                    'qa_seconds' => 180,
                    'show_slogan' => true,
                    'hand_raising_enabled' => true,
                    'public_hand_raising_enabled' => true,
                ]),
                'capabilities' => ['phases' => ['qa'], 'sides' => false, 'slogan' => true],
            ],
            'presentation' => [
                'room_defaults' => [
                    'timing_mode' => 'individual',
                    'order_mode' => 'manual',
                    'global_seconds' => 600,
                    'public_enabled' => true,
                    'live_files_enabled' => true,
                    'screen_share_enabled' => true,
                ],
                'mode_defaults' => array_merge(self::baseModeDefaults(), [
                    'qa_enabled' => true,
                    'qa_seconds' => 300,
                    'slide_focus' => true,
                    'hand_raising_enabled' => true,
                    'public_hand_raising_enabled' => true,
                ]),
                'capabilities' => ['phases' => ['qa'], 'sides' => false, 'slogan' => true],
            ],
            'classroom' => [
                'room_defaults' => [
                    'timing_mode' => 'individual',
                    'order_mode' => 'manual',
                    'global_seconds' => 120,
                    'public_enabled' => true,
                    'speaker_mode_enabled' => true,
                    'live_files_enabled' => true,
                    'screen_share_enabled' => true,
                ],
                'mode_defaults' => array_merge(self::baseModeDefaults(), [
                    'hand_raising_enabled' => true,
                    'public_hand_raising_enabled' => true,
                    'attendance_enabled' => true,
                    'qa_enabled' => false,
                    'qa_seconds' => 120,
                ]),
                'capabilities' => ['phases' => ['qa'], 'sides' => false, 'slogan' => true],
            ],
            'brainstorming' => [
                'room_defaults' => [
                    'timing_mode' => 'global',
                    'order_mode' => 'manual',
                    'global_seconds' => 120,
                    'public_enabled' => true,
                    'speaker_mode_enabled' => true,
                    'live_files_enabled' => false,
                    'screen_share_enabled' => true,
                ],
                'mode_defaults' => array_merge(self::baseModeDefaults(), [
                    'auto_overtime' => true,
                    'hand_raising_enabled' => true,
                    'public_hand_raising_enabled' => true,
                    'notes_enabled' => true,
                    'notes_public' => false,
                ]),
                'capabilities' => ['phases' => [], 'sides' => false, 'slogan' => true],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function baseModeDefaults(): array
    {
        return [
            'auto_overtime' => false,
            'alternating_sides' => false,
            'side_a_label' => '',
            'side_b_label' => '',
            'rebuttal_enabled' => false,
            'rebuttal_seconds' => 120,
            'equal_time' => false,
            'qa_enabled' => false,
            'qa_seconds' => 180,
            'slide_focus' => false,
            'show_slogan' => false,
            'hand_raising_enabled' => false,
            'public_hand_raising_enabled' => false,
            'attendance_enabled' => false,
            'notes_enabled' => false,
            'notes_public' => false,
        ];
    }

    public static function normalizeMode(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));
        if ($mode === '') {
            return 'custom';
        }
        if (! in_array($mode, self::MODES, true)) {
            throw new ValidationAppError('حالت اتاق انتخاب‌شده معتبر نیست.');
        }

        return $mode;
    }

    /** @return array<string, mixed> */
    public static function modeSettings(Room $room): array
    {
        $presets = self::presets();
        $mode = in_array($room->room_mode, self::MODES, true) ? $room->room_mode : 'custom';
        $defaults = $presets[$mode]['mode_defaults'];
        $stored = is_array($room->mode_settings) ? $room->mode_settings : [];

        return self::sanitizeModeSettings($mode, array_merge($defaults, $stored));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitizeModeSettings(string $mode, array $input): array
    {
        $presets = self::presets();
        $defaults = $presets[$mode]['mode_defaults'] ?? self::baseModeDefaults();
        $out = [];
        $boolKeys = [
            'auto_overtime', 'alternating_sides', 'rebuttal_enabled', 'equal_time',
            'qa_enabled', 'slide_focus', 'show_slogan', 'hand_raising_enabled',
            'public_hand_raising_enabled', 'attendance_enabled', 'notes_enabled', 'notes_public',
        ];
        foreach ($boolKeys as $key) {
            $out[$key] = array_key_exists($key, $input)
                ? filter_var($input[$key], FILTER_VALIDATE_BOOL)
                : (bool) $defaults[$key];
        }
        foreach (['rebuttal_seconds', 'qa_seconds'] as $key) {
            $val = array_key_exists($key, $input) ? (int) $input[$key] : (int) $defaults[$key];
            if ($val < 10 || $val > 7200) {
                throw new ValidationAppError('مدت مرحلهٔ فرعی باید بین ۱۰ ثانیه تا ۲ ساعت باشد.');
            }
            $out[$key] = $val;
        }
        foreach (['side_a_label', 'side_b_label'] as $key) {
            $val = array_key_exists($key, $input) ? (string) $input[$key] : (string) $defaults[$key];
            $out[$key] = mb_substr(Mas::normalizeText($val, 'fa'), 0, 60);
        }

        return $out;
    }

    /**
     * ادغام دادهٔ ورودی ساخت اتاق با پیش‌تنظیم حالت انتخابی (و در صورت نبود ورودی،
     * پیش‌فرض‌های اتاق کاربر از صفحهٔ تنظیمات حرفه‌ای).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $userDefaults
     * @return array<string, mixed>
     */
    public static function applyCreateDefaults(array $data, ?array $userDefaults = null): array
    {
        $modeInput = $data['room_mode'] ?? ($userDefaults['room_mode'] ?? 'custom');
        $mode = self::normalizeMode(is_string($modeInput) ? $modeInput : 'custom');
        $preset = self::presets()[$mode];

        $merged = [];
        if (is_array($userDefaults)) {
            $allowedUserDefaultKeys = [
                'capacity', 'timing_mode', 'global_seconds', 'order_mode', 'recording_enabled',
                'live_files_enabled', 'speaker_mode_enabled', 'speaker_uploads_enabled',
                'public_enabled', 'screen_share_enabled', 'speaker_screen_share_enabled',
            ];
            foreach ($allowedUserDefaultKeys as $key) {
                if (array_key_exists($key, $userDefaults)) {
                    $merged[$key] = $userDefaults[$key];
                }
            }
        }
        // اولویت: مقدار صریح فرم > پیش‌فرض شخصی کاربر > پیش‌فرض مد انتخابی
        $explicit = array_filter($data, fn ($v) => $v !== null);
        $merged = array_merge($preset['room_defaults'], $merged, $explicit);
        $merged['room_mode'] = $mode;

        $modeInputSettings = isset($data['mode_settings']) && is_array($data['mode_settings'])
            ? $data['mode_settings']
            : [];
        $merged['mode_settings'] = self::sanitizeModeSettings(
            $mode,
            array_merge($preset['mode_defaults'], $modeInputSettings),
        );

        return $merged;
    }

    public static function effectiveModeSettingsArray(Room $room): array
    {
        return self::modeSettings($room);
    }

    public static function setting(Room $room, string $key, mixed $default = null): mixed
    {
        $all = self::modeSettings($room);

        return $all[$key] ?? $default;
    }

    /** @return list<string> */
    public static function allowedPhases(Room $room): array
    {
        $settings = self::modeSettings($room);
        $phases = [];
        if ($settings['rebuttal_enabled']) {
            $phases[] = 'rebuttal';
        }
        if ($settings['qa_enabled']) {
            $phases[] = 'qa';
        }

        return $phases;
    }

    public static function phaseLimitSeconds(Room $room, string $phase): int
    {
        $settings = self::modeSettings($room);

        return match ($phase) {
            'rebuttal' => (int) $settings['rebuttal_seconds'],
            'qa' => (int) $settings['qa_seconds'],
            default => 0,
        };
    }

    /**
     * در مناظره با نوبت متناوب، نفر بعدی از طرف مقابل انتخاب می‌شود (در صورت وجود).
     *
     * @param  list<Speaker>  $remaining
     */
    public static function pickNextSpeaker(Room $room, Speaker $current, array $remaining): ?Speaker
    {
        if ($remaining === []) {
            return null;
        }
        $settings = self::modeSettings($room);
        if ($settings['alternating_sides'] && $current->side !== '') {
            $opposite = array_values(array_filter(
                $remaining,
                fn (Speaker $s) => $s->side !== '' && $s->side !== $current->side,
            ));
            $pool = $opposite !== [] ? $opposite : $remaining;
            foreach ($pool as $candidate) {
                if ($candidate->order_index > $current->order_index) {
                    return $candidate;
                }
            }

            return $pool[0];
        }
        foreach ($remaining as $candidate) {
            if ($candidate->order_index > $current->order_index) {
                return $candidate;
            }
        }

        return $remaining[0];
    }

    public static function normalizeSide(?string $side): string
    {
        $raw = mb_strtolower(Mas::normalizeText($side ?? '', 'fa'));
        if ($raw === '') {
            return '';
        }
        if (in_array($raw, ['a', 'pro', 'for', 'yes', 'team_a', 'team a', 'موافق', 'طرف الف', 'الف', '1', 'طرف اول', 'مع'], true)) {
            return 'a';
        }
        if (in_array($raw, ['b', 'con', 'against', 'no', 'team_b', 'team b', 'مخالف', 'طرف ب', 'ب', '2', 'طرف دوم', 'ضد'], true)) {
            return 'b';
        }

        return mb_substr((string) $side, 0, 32);
    }

    /** برچسب‌های محلی‌شدهٔ طرفین مناظره بر اساس زبان اتاق. */
    public static function sideLabels(Room $room): array
    {
        $settings = self::modeSettings($room);
        $locale = Mas::normalizeLocale($room->locale ?: 'fa');
        $defaults = match ($locale) {
            'en' => ['a' => 'Pro', 'b' => 'Con'],
            'ar' => ['a' => 'مؤيد', 'b' => 'معارض'],
            default => ['a' => 'موافق', 'b' => 'مخالف'],
        };

        return [
            'a' => $settings['side_a_label'] !== '' ? $settings['side_a_label'] : $defaults['a'],
            'b' => $settings['side_b_label'] !== '' ? $settings['side_b_label'] : $defaults['b'],
        ];
    }

    /** فهرست حالت‌ها با برچسب و توضیح سه‌زبانه برای فرم ساخت اتاق. */
    public static function catalog(string $locale = 'fa'): array
    {
        $locale = Mas::normalizeLocale($locale);
        $meta = [
            'custom' => [
                'fa' => ['شخصی', 'همهٔ تنظیمات زمان‌بندی، ترتیب و امکانات آزاد است.'],
                'en' => ['Custom', 'Full control over timing, ordering, and room features.'],
                'ar' => ['مخصص', 'تحكم كامل في التوقيت والترتيب وميزات الغرفة.'],
            ],
            'debate' => [
                'fa' => ['مناظره', 'دو طرف موافق و مخالف، نوبت متناوب و مرحلهٔ نقد و پاسخ.'],
                'en' => ['Debate', 'Pro/Con sides, alternating turns, and rebuttal rounds.'],
                'ar' => ['مناظرة', 'طرفا التأييد والمعارضة، أدوار متناوبة وجولة رد.'],
            ],
            'election' => [
                'fa' => ['انتخابات', 'معرفی کاندیداها با شعار، زمان برابر و پرسش‌وپاسخ.'],
                'en' => ['Election', 'Candidate profiles with slogans, equal speaking time, and Q&A.'],
                'ar' => ['انتخابات', 'ملفات المرشحين مع الشعارات، وقت متساوٍ وأسئلة وأجوبة.'],
            ],
            'presentation' => [
                'fa' => ['ارائه', 'تمرکز روی اسلاید و اشتراک صفحه با تایمر جداگانهٔ پرسش‌وپاسخ.'],
                'en' => ['Presentation', 'Slide and screen-share focus with a dedicated Q&A timer.'],
                'ar' => ['عرض تقديمي', 'تركيز على الشرائح ومشاركة الشاشة مع مؤقت للأسئلة.'],
            ],
            'classroom' => [
                'fa' => ['کلاس', 'بالا بردن دست، صف درخواست صحبت و ثبت حضور آنلاین.'],
                'en' => ['Classroom', 'Raise hand, speaking queue, and online attendance tracking.'],
                'ar' => ['فصل دراسي', 'رفع اليد، قائمة طلبات التحدث وتسجيل الحضور.'],
            ],
            'brainstorming' => [
                'fa' => ['هم‌اندیشی', 'تایمر انعطاف‌پذیر با هشدار نرم، صف نوبت و یادداشت‌های جمعی.'],
                'en' => ['Brainstorming', 'Flexible soft-warning timer, turn queue, and shared notes.'],
                'ar' => ['عصف ذهني', 'مؤقت مرن بتنبيه لطيف، قائمة أدوار وملاحظات مشتركة.'],
            ],
        ];

        $result = [];
        foreach (self::presets() as $key => $preset) {
            [$label, $description] = $meta[$key][$locale];
            $result[] = [
                'key' => $key,
                'label' => $label,
                'description' => $description,
                'room_defaults' => $preset['room_defaults'],
                'mode_defaults' => $key === 'debate'
                    ? array_merge($preset['mode_defaults'], [
                        'side_a_label' => $locale === 'en' ? 'Pro' : ($locale === 'ar' ? 'مؤيد' : 'موافق'),
                        'side_b_label' => $locale === 'en' ? 'Con' : ($locale === 'ar' ? 'معارض' : 'مخالف'),
                    ])
                    : $preset['mode_defaults'],
                'capabilities' => $preset['capabilities'],
            ];
        }

        return $result;
    }
}
