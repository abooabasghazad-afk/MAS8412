<?php

namespace App\Http\Middleware;

use App\Support\I18n;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * انتخاب زبان پاسخ‌ها از هدر X-Locale / Accept-Language یا پارامتر locale.
 * زبان ذخیره‌شده در پروفایل کاربر توسط فرانت‌اند در هدر فرستاده می‌شود.
 */
class SetLocaleMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $candidate = $request->header('X-Locale')
            ?? $request->input('locale')
            ?? $request->query('locale');

        if (! $candidate) {
            $accept = (string) $request->header('Accept-Language', '');
            $first = trim(explode(',', $accept)[0] ?? '');
            $candidate = substr($first, 0, 2);
        }

        I18n::setLocale(is_string($candidate) ? $candidate : null);

        return $next($request);
    }
}
