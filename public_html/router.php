<?php

/**
 * روتر محلی برای دیدن سایت با سرور توکار PHP — بدون نیاز به Apache/Nginx.
 *
 * اجرا از ریشهٔ پروژه:
 *   php -S 127.0.0.1:8080 -t public_html public_html/router.php
 *
 * این فایل همان کاری را می‌کند که public_html/.htaccess روی هاست انجام می‌دهد:
 *   /api، /health، /ready  →  لاراول (index.php)
 *   فایل واقعی (assets…)   →  همان فایل
 *   بقیهٔ مسیرها            →  SPA (index.html)
 *
 * روی هاست واقعی این فایل استفاده نمی‌شود و درخواست مستقیم به آن ۴۰۴ می‌دهد.
 */

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$target = __DIR__ . $path;

// فایل واقعی (استاتیک، فاویکون، setup_admin.php و…) را به خود سرور بسپار
if ($path !== '/' && is_file($target)) {
    return false;
}

// API و مسیرهای سلامت → فرانت‌کنترلر لاراول
if (preg_match('#^/(api|health|ready)(/|$)#', $path) === 1) {
    require __DIR__ . '/index.php';

    return true;
}

// بقیهٔ مسیرها (React Router) → index.html
header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/index.html');

return true;
