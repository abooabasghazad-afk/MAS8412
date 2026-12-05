<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\SiteConfig;
use Illuminate\Http\JsonResponse;

/** اطلاعات عمومی سایت برای صفحهٔ ورود/ثبت‌نام (بدون نیاز به احراز هویت). */
class SiteMetaController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'meta' => [
                'registration_enabled' => SiteConfig::registrationEnabled(),
                'support_enabled' => SiteConfig::supportEnabled(),
                'default_language' => (string) SiteConfig::get('default_language', 'fa'),
                'languages' => ['fa', 'en', 'ar'],
                'max_room_capacity' => (int) SiteConfig::get('max_room_capacity', 100),
                'max_rooms_per_user' => (int) SiteConfig::get('max_rooms_per_user', 50),
                'max_upload_mb' => (int) SiteConfig::get('max_upload_mb', 50),
                'ice_servers' => $this->iceServers(),
            ],
        ]);
    }

    /**
     * سرورهای ICE برای WebRTC: STUN همیشه، TURN در صورت تنظیم متغیرهای محیطی.
     *
     * @return array<int, array<string, mixed>>
     */
    private function iceServers(): array
    {
        $servers = [['urls' => (string) config('mas.rtc_stun_url', 'stun:stun.l.google.com:19302')]];
        $turnUrl = (string) config('mas.rtc_turn_url', '');
        if ($turnUrl !== '') {
            $servers[] = [
                'urls' => $turnUrl,
                'username' => (string) config('mas.rtc_turn_username', ''),
                'credential' => (string) config('mas.rtc_turn_credential', ''),
            ];
        }

        return $servers;
    }
}
