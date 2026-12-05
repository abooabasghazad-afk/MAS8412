<?php

namespace App\Http\Middleware;

use App\Services\SiteSettings;
use App\Support\Mas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تعیین زبان پاسخ‌های API:
 * ۱) هدر X-Mas-Locale یا پارامتر ?lang= (اولویت صریح کلاینت)
 * ۲) زبان ذخیره‌شده در پروفایل کاربر (در AuthenticateMas اعمال می‌شود)
 * ۳) هدر Accept-Language مرورگر
 * ۴) زبان پیش‌فرض سایت از تنظیمات مدیر (پیش‌فرض: fa)
 */
class SetMasLocale
{
    public function __construct(private readonly SiteSettings $siteSettings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $explicit = $request->headers->get('X-Mas-Locale') ?: $request->query('lang');
        if (is_string($explicit) && $explicit !== '') {
            $locale = Mas::normalizeLocale($explicit, $this->siteSettings->defaultLocale());
            $request->attributes->set('mas_locale_explicit', true);
        } else {
            $accept = (string) $request->headers->get('Accept-Language', '');
            $base = strtolower(substr($accept, 0, 2));
            $locale = in_array($base, Mas::SUPPORTED_LOCALES, true) ? $base : $this->siteSettings->defaultLocale();
        }

        app()->setLocale($locale);
        $request->attributes->set('mas_locale', $locale);

        $response = $next($request);
        $response->headers->set('Content-Language', (string) app()->getLocale());

        return $response;
    }
}
