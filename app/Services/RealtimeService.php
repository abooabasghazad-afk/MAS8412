<?php

namespace App\Services;

use App\Support\Settings;

/**
 * صدور و اعتبارسنجی بلیت‌های کوتاه‌عمر HMAC برای سرور WebSocket اختصاصی،
 * ساخت تنظیمات ICE (STUN/TURN با پشتیبانی اعتبارنامهٔ موقت coturn) و
 * ارسال رویدادهای fire-and-forget از PHP به سرور لحظه‌ای.
 */
class RealtimeService
{
    /** @var null|callable(string, string, string): void تزریق تست برای publish */
    public static $transportOverride = null;

    public function __construct(private readonly Settings $settings)
    {
    }

    public function secret(): string
    {
        $configured = (string) $this->settings->get('realtime_secret', '');
        if (strlen($configured) >= 32) {
            return $configured;
        }

        return $this->settings->secretKey();
    }

    public function publicWsUrl(): string
    {
        return rtrim((string) $this->settings->get('realtime_ws_public_url', ''), '/');
    }

    public static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): string|false
    {
        $pad = (4 - strlen($encoded) % 4) % 4;

        return base64_decode(strtr($encoded.str_repeat('=', $pad), '-_', '+/'), true);
    }

    /** @param array<string, mixed> $claims */
    public function issueTicket(array $claims, ?int $ttlSeconds = null): string
    {
        $now = time();
        $ttl = $ttlSeconds ?? max(30, (int) $this->settings->get('realtime_ticket_ttl_seconds', 120));
        $claims['iat'] = $now;
        $claims['exp'] = $now + $ttl;
        $payload = self::base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_UNICODE));
        $signature = self::base64UrlEncode(hash_hmac('sha256', $payload, $this->secret(), true));

        return $payload.'.'.$signature;
    }

    /** @return array<string, mixed>|null */
    public function verifyTicket(string $ticket): ?array
    {
        $parts = explode('.', $ticket);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $signature] = $parts;
        $expected = self::base64UrlEncode(hash_hmac('sha256', $payload, $this->secret(), true));
        if (! hash_equals($expected, $signature)) {
            return null;
        }
        $decoded = self::base64UrlDecode($payload);
        if ($decoded === false) {
            return null;
        }
        $claims = json_decode($decoded, true);
        if (! is_array($claims) || ! isset($claims['exp']) || (int) $claims['exp'] < time()) {
            return null;
        }

        return $claims;
    }

    public function signInternalBody(string $body): string
    {
        return hash_hmac('sha256', $body, $this->secret());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function iceServers(): array
    {
        $servers = [];
        $stun = $this->splitUrls((string) $this->settings->get('stun_urls', ''));
        if ($stun !== []) {
            $servers[] = ['urls' => count($stun) === 1 ? $stun[0] : $stun];
        }

        $turnUrls = $this->splitUrls((string) $this->settings->get('turn_urls', ''));
        if ($turnUrls !== []) {
            $turnSecret = (string) $this->settings->get('turn_secret', '');
            $staticUser = (string) $this->settings->get('turn_username', '');
            $staticCred = (string) $this->settings->get('turn_credential', '');
            if ($turnSecret !== '') {
                $ttl = max(60, (int) $this->settings->get('turn_ttl_seconds', 3600));
                $prefix = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $this->settings->get('turn_user_prefix', 'mas')) ?: 'mas';
                $username = (time() + $ttl).':'.$prefix.bin2hex(random_bytes(4));
                $credential = base64_encode(hash_hmac('sha1', $username, $turnSecret, true));
                $servers[] = [
                    'urls' => count($turnUrls) === 1 ? $turnUrls[0] : $turnUrls,
                    'username' => $username,
                    'credential' => $credential,
                ];
            } elseif ($staticUser !== '' && $staticCred !== '') {
                $servers[] = [
                    'urls' => count($turnUrls) === 1 ? $turnUrls[0] : $turnUrls,
                    'username' => $staticUser,
                    'credential' => $staticCred,
                ];
            }
        }

        return $servers;
    }

    /** @return list<string> */
    private function splitUrls(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($raw)) ?: [] as $url) {
            if (preg_match('#^(stun|stuns|turn|turns):#i', $url)) {
                $out[] = $url;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * ارسال غیرمسدودکنندهٔ رویداد به سرور WebSocket. خرابی سرور لحظه‌ای هرگز
     * نباید API اصلی را متوقف کند (فرانت‌اند همیشه fallback پولینگ HTTP دارد).
     *
     * @param  array<string, mixed>  $payload
     */
    public function publish(string $channel, string $event, array $payload = []): void
    {
        $baseUrl = rtrim((string) $this->settings->get('realtime_internal_url', ''), '/');
        if (self::$transportOverride !== null) {
            (self::$transportOverride)($channel, $event, json_encode($payload) ?: '{}');

            return;
        }
        if ($baseUrl === '') {
            return;
        }

        $body = (string) json_encode([
            'channel' => $channel,
            'event' => $event,
            'payload' => $payload,
            'ts' => time(),
        ], JSON_UNESCAPED_UNICODE);
        $parts = parse_url($baseUrl);
        if (! is_array($parts) || empty($parts['host'])) {
            return;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $host = (string) $parts['host'];
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $path = rtrim((string) ($parts['path'] ?? ''), '/').'/internal/publish';
        $remote = ($scheme === 'https' ? 'tls://' : 'tcp://').$host.':'.$port;

        try {
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client($remote, $errno, $errstr, 0.15);
            if (! is_resource($socket)) {
                return;
            }
            $signature = $this->signInternalBody($body);
            $hostHeader = $host.(in_array($port, [80, 443], true) ? '' : ':'.$port);
            $request = "POST {$path} HTTP/1.1\r\n"
                ."Host: {$hostHeader}\r\n"
                ."Content-Type: application/json\r\n"
                ."X-MAS-Signature: {$signature}\r\n"
                .'Content-Length: '.strlen($body)."\r\n"
                ."Connection: close\r\n\r\n"
                .$body;
            @stream_set_timeout($socket, 0, 150000);
            @fwrite($socket, $request);
            // خواندن کوتاه خط وضعیت پاسخ جلوی RST ناشی از بستن سوکت با دادهٔ خوانده‌نشده را می‌گیرد.
            @fread($socket, 256);
            @fclose($socket);
        } catch (\Throwable) {
            // best-effort — polling همچنان منبع جایگزین است.
        }
    }
}
