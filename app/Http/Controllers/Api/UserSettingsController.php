<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Presenters\MasPresenter;
use App\Services\AdminService;
use App\Services\AuthService;
use App\Services\QuotaService;
use App\Services\SecurityService;
use App\Services\SupportService;
use App\Services\UserPreferencesService;
use App\Support\Mas;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Cookie;

/** تنظیمات حرفه‌ای کاربر، نشست‌های فعال و مدیریت حساب. */
class UserSettingsController extends Controller
{
    public function __construct(
        private readonly QuotaService $quotas,
        private readonly AdminService $adminService,
        private readonly AuthService $authService,
        private readonly SecurityService $security,
        private readonly SupportService $support,
        private readonly Settings $settings,
    ) {
    }

    private function user(Request $request): User
    {
        return $request->attributes->get('mas_user');
    }

    private function rawSessionToken(Request $request): string
    {
        $cookie = (string) $request->cookie((string) $this->settings->get('cookie_name', 'mas_session'), '');
        if ($cookie !== '') {
            return $cookie;
        }
        $auth = (string) $request->headers->get('authorization', '');

        return str_starts_with($auth, 'Bearer ') ? trim(substr($auth, 7)) : '';
    }

    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'ok' => true,
            'user' => MasPresenter::user($user),
            'settings' => $this->payload($user),
        ]);
    }

    private function payload(User $user): array
    {
        return [
            'locale' => Mas::normalizeLocale((string) ($user->locale ?: 'fa')),
            'direction' => Mas::directionForLocale((string) ($user->locale ?: 'fa')),
            'number_format' => in_array($user->number_format, UserPreferencesService::NUMBER_FORMATS, true)
                ? $user->number_format
                : 'persian',
            'theme' => in_array($user->theme, UserPreferencesService::THEMES, true) ? $user->theme : 'dark',
            'font_scale' => in_array($user->font_scale, UserPreferencesService::FONT_SCALES, true)
                ? $user->font_scale
                : 'normal',
            'timezone' => $user->timezone,
            'calendar' => $user->calendar,
            'preferences' => UserPreferencesService::effectivePreferences($user),
            'default_room_settings' => UserPreferencesService::effectiveRoomTemplate($user),
            'quotas' => $this->quotas->summaryForUser($user),
            'support' => $this->support->unreadSummary($user),
            'options' => [
                'locales' => Mas::SUPPORTED_LOCALES,
                'themes' => UserPreferencesService::THEMES,
                'font_scales' => UserPreferencesService::FONT_SCALES,
                'number_formats' => UserPreferencesService::NUMBER_FORMATS,
                'calendars' => ['jalali', 'gregorian', 'hijri'],
            ],
        ];
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['nullable', Rule::in(Mas::SUPPORTED_LOCALES)],
            'number_format' => ['nullable', Rule::in(UserPreferencesService::NUMBER_FORMATS)],
            'theme' => ['nullable', Rule::in(UserPreferencesService::THEMES)],
            'font_scale' => ['nullable', Rule::in(UserPreferencesService::FONT_SCALES)],
            'timezone' => ['nullable', 'string', 'max:64', Rule::in(timezone_identifiers_list())],
            'calendar' => ['nullable', Rule::in(['jalali', 'gregorian', 'hijri'])],
            'account_name' => ['nullable', 'string', 'max:120'],
            'job' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'preferences' => ['nullable', 'array'],
            'default_room_settings' => ['nullable', 'array'],
        ]);

        $user = $this->user($request);
        if (isset($data['locale'])) {
            $user->locale = $data['locale'];
        }
        $locale = Mas::normalizeLocale((string) ($user->locale ?: 'fa'));
        foreach (['number_format', 'theme', 'font_scale', 'timezone', 'calendar'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '') {
                $user->{$field} = $data[$field];
            }
        }
        if (array_key_exists('account_name', $data)) {
            $user->account_name = Mas::normalizeText((string) $data['account_name'], $locale);
        }
        if (array_key_exists('job', $data)) {
            $user->job = Mas::normalizeText((string) $data['job'], $locale);
        }
        if (array_key_exists('age', $data)) {
            $user->age = $data['age'];
        }
        if (isset($data['preferences'])) {
            $user->preferences = UserPreferencesService::sanitizePreferences(
                $data['preferences'],
                UserPreferencesService::effectivePreferences($user),
            );
        }
        if (isset($data['default_room_settings'])) {
            $user->default_room_settings = UserPreferencesService::sanitizeRoomTemplate(
                $data['default_room_settings'],
                UserPreferencesService::effectiveRoomTemplate($user),
            );
        }
        $user->updated_at_ms = Mas::nowMs();
        $user->save();

        return response()->json([
            'ok' => true,
            'user' => MasPresenter::user($user),
            'settings' => $this->payload($user),
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'sessions' => $this->adminService->listUserSessions(
                $this->user($request)->id,
                $this->rawSessionToken($request),
            ),
        ]);
    }

    public function revokeSession(Request $request, int $sessionId): JsonResponse
    {
        $user = $this->user($request);
        $current = $request->attributes->get('mas_session');
        if ($current && (int) $current->id === $sessionId) {
            throw new ValidationAppError('برای خروج از دستگاه فعلی از دکمهٔ خروج از حساب استفاده کنید.');
        }
        $this->adminService->revokeSession(
            $user->id,
            $sessionId,
            $user,
            $this->security->extractClientIp($request),
        );

        return response()->json(['ok' => true]);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $count = $this->authService->revokeOtherSessions(
            $this->user($request),
            $this->rawSessionToken($request),
        );

        return response()->json(['ok' => true, 'revoked_count' => $count]);
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:128'],
        ]);
        $user = $this->user($request);
        [$valid] = $this->security->verifyPassword($data['current_password'], $user->password_hash);
        if (! $valid) {
            throw new ValidationAppError('رمز عبور فعلی نادرست است.');
        }
        if ($user->role === 'admin' && $user->is_active) {
            $otherAdmins = User::query()->where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->count();
            if ($otherAdmins === 0) {
                throw new ValidationAppError('شما تنها مدیر فعال سامانه هستید؛ پیش از حذف حساب، مدیر دیگری تعیین کنید.');
            }
        }

        $this->adminService->purgeUser(
            $user,
            $user,
            $this->security->extractClientIp($request),
            'account_self_deleted',
        );

        $domain = (string) $this->settings->get('cookie_domain', '');
        $response = response()->json(['ok' => true, 'message' => 'حساب کاربری و اطلاعات آن حذف شد.']);
        foreach (['cookie_name', 'csrf_cookie_name'] as $key) {
            $response->headers->setCookie(new Cookie(
                (string) $this->settings->get($key),
                '', time() - 3600, '/', $domain !== '' ? $domain : null,
            ));
        }

        return $response;
    }
}
