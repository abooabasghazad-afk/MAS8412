<?php

namespace App\Support;

/**
 * ابزارهای متنی/زمانی معادل mas_app/core/security.py (بخش نرمال‌سازی) و
 * mas_app/core/timeutil.py. همهٔ زمان‌ها epoch میلی‌ثانیهٔ UTC هستند.
 */
class Mas
{
    public const SUPPORTED_LOCALES = ['fa', 'en', 'ar'];

    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** مدت سپری‌شده؛ هرگز منفی نمی‌شود (ساعت سرور اگر عقب برگردد تایمر عقب نمی‌رود). */
    public static function nonNegativeDelta(?int $startedAtMs, ?int $nowMs = null): int
    {
        if (! $startedAtMs) {
            return 0;
        }
        $delta = ($nowMs ?? self::nowMs()) - $startedAtMs;

        return max(0, $delta);
    }

    private const ARABIC_TO_PERSIAN = [
        'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    private const DIGITS_TO_ASCII = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0',
    ];

    /** فقط ارقام فارسی/عربی را به لاتین تبدیل می‌کند؛ حروف عربی دست‌نخورده می‌مانند. */
    public static function toEnglishDigits(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return strtr($text, self::DIGITS_TO_ASCII);
    }

    public static function normalizeLocale(?string $locale, string $fallback = 'fa'): string
    {
        $candidate = strtolower(trim((string) $locale));
        $candidate = str_replace('_', '-', $candidate);
        $base = explode('-', $candidate)[0] ?? '';

        return in_array($base, self::SUPPORTED_LOCALES, true) ? $base : $fallback;
    }

    public static function directionForLocale(?string $locale): string
    {
        return self::normalizeLocale($locale) === 'en' ? 'ltr' : 'rtl';
    }

    /**
     * یکسان‌سازی حروف و ارقام عربی/فارسی و حذف نویسه‌های کنترلی.
     * رفتار قبلی برای فارسی دقیقاً حفظ شده است؛ حتی اگر ext-intl نصب نباشد هم کار می‌کند.
     */
    public static function normalizePersianText(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }
        $normalized = class_exists(\Normalizer::class)
            ? \Normalizer::normalize($text, \Normalizer::NFC)
            : $text;
        if ($normalized === false || $normalized === null) {
            $normalized = $text;
        }
        $translated = strtr($normalized, self::ARABIC_TO_PERSIAN);

        return trim(self::stripUnsafeControls($translated));
    }

    /**
     * حذف نویسه‌های کنترلی و نامرئی خطرناک (Bidi override/isolate، zero-width space،
     * BOM و soft hyphen) بدون حذف نیم‌فاصله (U+200C) و ZWJ (U+200D) که برای نگارش
     * درست فارسی و عربی لازم‌اند.
     */
    private static function stripUnsafeControls(string $text): string
    {
        return preg_replace(
            '~[\x{00}-\x{08}\x{0B}\x{0C}\x{0E}-\x{1F}\x{7F}-\x{9F}\p{Co}\p{Cs}\p{Cn}\x{00AD}\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]~u',
            '',
            $text,
        ) ?? $text;
    }

    /**
     * نرمال‌سازی حساس به زبان: در حالت عربی/انگلیسی املای حروف عربی (ي، ك، ة)
     * حفظ می‌شود و فقط نویسه‌های کنترلی نامرئی خطرناک حذف می‌شوند.
     */
    public static function normalizeText(?string $text, string $locale = 'fa'): string
    {
        $locale = self::normalizeLocale($locale);
        if ($locale === 'fa') {
            return self::normalizePersianText($text);
        }
        if ($text === null || $text === '') {
            return '';
        }
        $normalized = class_exists(\Normalizer::class)
            ? \Normalizer::normalize($text, \Normalizer::NFC)
            : $text;
        if ($normalized === false || $normalized === null) {
            $normalized = $text;
        }

        return trim(self::stripUnsafeControls($normalized));
    }

    /** نرمال‌سازی نام کاربری برای نمایش (فاصله‌های اضافی حذف می‌شود). */
    public static function normalizeUsername(?string $raw): string
    {
        $clean = self::normalizePersianText($raw ?? '');

        return preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    }

    /**
     * کلید یکتایی/جست‌وجوی نام کاربری (بی‌حساسیت به بزرگی/کوچکی و نویسه‌های معادل).
     * توجه (B-11): نام‌هایی مثل «___» یا «---» به کلید خالی فرو می‌ریزند؛ لایهٔ
     * اعتبارسنجی ثبت‌نام کلید خالی را رد می‌کند تا دو حساب روی یک کلید نیفتند.
     */
    public static function usernameToKey(?string $username): string
    {
        $clean = self::normalizePersianText($username ?? '');
        $clean = mb_strtolower($clean);

        return str_replace([' ', '_', '-'], '', $clean);
    }

    /** پاک‌سازی نام فایل برای نمایش امن (حفظ حروف فارسی، حذف نویسه‌های خطرناک مسیر). */
    public static function sanitizeFilename(?string $name, string $fallback = 'file'): string
    {
        if ($name === null || $name === '') {
            return $fallback;
        }
        $clean = self::normalizePersianText($name);
        $safe = preg_replace('~[\\\\/*?:"<>|\x00-\x1F]~u', '', $clean) ?? '';
        $safe = preg_replace('/\.{2,}/', '.', $safe) ?? $safe; // جلوگیری از path traversal با نقطه‌های متوالی
        $safe = trim($safe, ' .');
        if ($safe === '') {
            return $fallback;
        }

        return mb_substr($safe, 0, 180);
    }

    /** قالب‌بندی میلی‌ثانیه به «دقیقه:ثانیه» برای گزارش PDF. */
    public static function formatMsToMinSec(int $ms): string
    {
        $totalSeconds = intdiv(max(0, $ms), 1000);

        return sprintf('%02d:%02d', intdiv($totalSeconds, 60), $totalSeconds % 60);
    }
}
