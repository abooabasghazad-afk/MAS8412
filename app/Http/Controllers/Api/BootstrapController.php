<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Presenters\MasPresenter;
use App\Services\QuotaService;
use App\Services\RealtimeService;
use App\Services\RoomModeService;
use App\Services\SiteSettings;
use App\Services\SupportService;
use App\Services\UserPreferencesService;
use App\Support\Mas;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * پیکربندی اولیهٔ کلاینت (عمومی + در صورت ورود، تنظیمات کاربر) در یک درخواست:
 * زبان‌ها، حالت‌های اتاق، اطلاعیه‌ها، وضعیت ثبت‌نام و پیکربندی WebRTC/WebSocket.
 */
class BootstrapController extends Controller
{
    public function __construct(
        private readonly SiteSettings $siteSettings,
        private readonly RealtimeService $realtime,
        private readonly QuotaService $quotas,
        private readonly SupportService $support,
        private readonly Settings $settings,
        private readonly \App\Services\AuthService $authService,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $user = null;
        $token = (string) $request->cookie((string) $this->settings->get('cookie_name', 'mas_session'), '');
        $auth = (string) $request->headers->get('authorization', '');
        if ($token === '' && str_starts_with($auth, 'Bearer ')) {
            $token = trim(substr($auth, 7));
        }
        if ($token !== '') {
            try {
                [$user] = $this->authService->getUserFromToken($token, touch: false);
            } catch (\Throwable) {
                $user = null;
            }
        }

        $requestedLocale = $request->query('lang')
            ?? $request->headers->get('X-Mas-Locale')
            ?? $request->headers->get('Accept-Language');
        $defaultLocale = $user
            ? Mas::normalizeLocale((string) ($user->locale ?: 'fa'))
            : Mas::normalizeLocale(
                is_string($requestedLocale) ? $requestedLocale : '',
                $this->siteSettings->defaultLocale(),
            );

        $announcement = (string) $this->siteSettings->get('announcement_text', '');

        return response()->json([
            'ok' => true,
            'app' => [
                'name' => 'MAS',
                'version' => '2.0.0',
                'locale' => $defaultLocale,
                'direction' => Mas::directionForLocale($defaultLocale),
                'locales' => [
                    ['code' => 'fa', 'label' => 'فارسی', 'direction' => 'rtl'],
                    ['code' => 'en', 'label' => 'English', 'direction' => 'ltr'],
                    ['code' => 'ar', 'label' => 'العربية', 'direction' => 'rtl'],
                ],
                'registration_enabled' => $this->siteSettings->registrationEnabled(),
                'support_enabled' => $this->siteSettings->supportEnabled(),
                'announcement' => $announcement !== '' ? [
                    'text' => $announcement,
                    'level' => (string) $this->siteSettings->get('announcement_level', 'info'),
                ] : null,
                'maintenance_notice' => (string) $this->siteSettings->get('maintenance_notice', ''),
                'limits' => [
                    'min_room_capacity' => $this->quotas->minRoomCapacity(),
                    'max_room_capacity' => $this->quotas->maxRoomCapacity($user),
                    'max_upload_mb' => $this->quotas->maxUploadMb(),
                    'allowed_extensions' => $this->settings->allowedExtensions(),
                ],
            ],
            'room_modes' => RoomModeService::catalog($defaultLocale),
            'realtime' => [
                'ws_url' => $this->realtime->publicWsUrl(),
                'ice_servers' => $this->realtime->iceServers(),
            ],
            'user' => $user ? MasPresenter::user($user) : null,
            'user_settings' => $user ? [
                'theme' => $user->theme ?: 'dark',
                'font_scale' => $user->font_scale ?: 'normal',
                'number_format' => $user->number_format ?: 'persian',
                'preferences' => UserPreferencesService::effectivePreferences($user),
                'default_room_settings' => UserPreferencesService::effectiveRoomTemplate($user),
                'quotas' => $this->quotas->summaryForUser($user),
                'support' => $this->support->unreadSummary($user),
            ] : null,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
