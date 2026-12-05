<?php

namespace App\Services;

use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\AuditLog;
use App\Models\AuthSession;
use App\Models\RecordingSession;
use App\Models\Room;
use App\Models\RoomState;
use App\Models\Speaker;
use App\Models\SpeechFile;
use App\Models\SupportThread;
use App\Models\User;
use App\Support\Mas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** معادل admin_service.py + داشبورد حرفه‌ای مدیریت کاربران، اتاق‌ها، سهمیه‌ها، نشست‌ها و آمار. */
class AdminService
{
    public function __construct(
        private readonly QuotaService $quotas,
        private readonly SecurityService $security,
        private readonly AuthService $authService,
        private readonly RoomService $roomService,
        private readonly TimerService $timerService,
        private readonly ScreenShareService $screenShare,
    ) {
    }

    /** @return array<string, mixed> */
    public static function stats(): array
    {
        $now = Mas::nowMs();
        $dayAgo = $now - 86400_000;
        $weekAgo = $now - 7 * 86400_000;
        $modeRows = Room::query()->selectRaw('room_mode, COUNT(*) as aggregate')->groupBy('room_mode')->pluck('aggregate', 'room_mode')->all();

        return [
            // کلیدهای اصلی نسخهٔ قبل (بدون تغییر قرارداد)
            'users_count' => User::query()->count(),
            'rooms_count' => Room::query()->count(),
            'recordings_count' => SpeechFile::query()->where('upload_type', 'recording')->count(),
            'total_storage_bytes' => (int) Room::query()->sum('storage_used_bytes'),
            // شاخص‌های تازهٔ داشبورد حرفه‌ای
            'active_users_count' => User::query()->where('is_active', true)->count(),
            'inactive_users_count' => User::query()->where('is_active', false)->count(),
            'admins_count' => User::query()->where('role', 'admin')->where('is_active', true)->count(),
            'locked_users_count' => User::query()->where('locked_until_ms', '>', $now)->count(),
            'online_users_24h' => User::query()->where('last_login_at_ms', '>=', $dayAgo)->count(),
            'active_sessions_count' => AuthSession::query()->where('expires_at_ms', '>', $now)->count(),
            'public_rooms_count' => Room::query()->where('public_enabled', true)->count(),
            'running_rooms_count' => RoomState::query()->where('running', true)->count(),
            'active_screen_shares_count' => Room::query()->where('screen_share_active', true)->count(),
            'active_recordings_count' => RecordingSession::query()->whereIn('status', RecordingService::BLOCKING_STATUSES)->count(),
            'speakers_count' => Speaker::query()->where('name', '!=', '')->count(),
            'online_speakers_count' => Speaker::query()
                ->where('presence_status', '!=', 'offline')
                ->where('presence_last_seen_at_ms', '>=', $now - 60000)
                ->count(),
            'files_count' => SpeechFile::query()->count(),
            'pending_file_reviews_count' => SpeechFile::query()->where('approval_status', 'pending')->count(),
            'open_support_threads_count' => SupportThread::query()->whereIn('status', ['open', 'answered'])->count(),
            'unread_support_messages_count' => (int) SupportThread::query()->sum('admin_unread_count'),
            'registrations_last_7d' => User::query()->where('created_at_ms', '>=', $weekAgo)->count(),
            'rooms_last_7d' => Room::query()->where('created_at_ms', '>=', $weekAgo)->count(),
            'audit_warnings_24h' => AuditLog::query()
                ->whereIn('severity', ['warning', 'error', 'security'])
                ->where('created_at_ms', '>=', $dayAgo)->count(),
            'room_modes_breakdown' => $modeRows,
            'server_time_ms' => $now,
        ];
    }

    /** سری زمانی روزانه برای نمودارهای داشبورد (سازگار با SQLite/MySQL/PostgreSQL). */
    public function analytics(int $days = 14, string $timezone = 'UTC'): array
    {
        $days = max(7, min(90, $days));
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = 'UTC';
        }
        $tz = new \DateTimeZone($timezone);
        $todayStart = CarbonImmutable::now($tz)->startOfDay();
        $start = $todayStart->subDays($days - 1);
        $startMs = $start->getTimestampMs();
        $nowMs = Mas::nowMs();

        $buckets = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $key = $day->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'label' => $day->format('m/d'),
                'start_ms' => $day->getTimestampMs(),
                'registrations' => 0,
                'rooms_created' => 0,
                'logins' => 0,
                'recordings_saved' => 0,
                'support_threads' => 0,
            ];
        }

        $fill = function (iterable $timestamps, string $field) use (&$buckets, $tz): void {
            foreach ($timestamps as $ms) {
                $key = CarbonImmutable::createFromTimestampMs((int) $ms, $tz)->format('Y-m-d');
                if (isset($buckets[$key])) {
                    $buckets[$key][$field]++;
                }
            }
        };

        $fill(User::query()->where('created_at_ms', '>=', $startMs)->where('created_at_ms', '<=', $nowMs)->pluck('created_at_ms'), 'registrations');
        $fill(Room::query()->where('created_at_ms', '>=', $startMs)->where('created_at_ms', '<=', $nowMs)->pluck('created_at_ms'), 'rooms_created');
        $fill(AuditLog::query()->where('action', 'login_success')->where('created_at_ms', '>=', $startMs)->where('created_at_ms', '<=', $nowMs)->pluck('created_at_ms'), 'logins');
        $fill(SpeechFile::query()->where('upload_type', 'recording')->where('created_at_ms', '>=', $startMs)->where('created_at_ms', '<=', $nowMs)->pluck('created_at_ms'), 'recordings_saved');
        $fill(SupportThread::query()->where('created_at_ms', '>=', $startMs)->where('created_at_ms', '<=', $nowMs)->pluck('created_at_ms'), 'support_threads');

        $topActions = AuditLog::query()
            ->selectRaw('action, COUNT(*) as aggregate')
            ->where('created_at_ms', '>=', $startMs)
            ->groupBy('action')->orderByDesc('aggregate')->limit(10)->pluck('aggregate', 'action')->all();

        $topStorageUsers = User::query()
            ->orderByDesc('storage_used_bytes')->limit(5)
            ->get(['id', 'username', 'account_name', 'storage_used_bytes'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'username' => $u->username,
                'account_name' => $u->account_name,
                'storage_used_bytes' => (int) $u->storage_used_bytes,
            ])->all();

        return [
            'timezone' => $timezone,
            'days' => array_values($buckets),
            'top_actions' => $topActions,
            'top_storage_users' => $topStorageUsers,
        ];
    }

    /** @return list<array<string, mixed>> سازگار با نسخهٔ قبل */
    public static function listUsers(int $limit = 50, int $offset = 0): array
    {
        return app(self::class)->searchUsers(limit: $limit, offset: $offset)['items'];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function searchUsers(
        int $limit = 50,
        int $offset = 0,
        ?string $q = null,
        ?string $role = null,
        ?string $status = null,
        string $sort = 'newest',
    ): array {
        $now = Mas::nowMs();
        $query = User::query();
        if ($q !== null && trim($q) !== '') {
            $term = trim($q);
            $key = Mas::usernameToKey($term);
            $query->where(function (Builder $w) use ($term, $key) {
                $w->where('username', 'like', '%'.$term.'%')
                    ->orWhere('account_name', 'like', '%'.$term.'%')
                    ->orWhere('job', 'like', '%'.$term.'%');
                if ($key !== '') {
                    $w->orWhere('username_key', 'like', '%'.$key.'%');
                }
                if (ctype_digit($term)) {
                    $w->orWhere('id', (int) $term);
                }
            });
        }
        if (in_array($role, ['user', 'admin'], true)) {
            $query->where('role', $role);
        }
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } elseif ($status === 'locked') {
            $query->where('locked_until_ms', '>', $now);
        }

        match ($sort) {
            'oldest' => $query->orderBy('id'),
            'storage' => $query->orderByDesc('storage_used_bytes'),
            'last_login' => $query->orderByDesc('last_login_at_ms'),
            'username' => $query->orderBy('username_key'),
            default => $query->orderByDesc('id'),
        };

        $total = (clone $query)->count();
        $users = $query->offset($offset)->limit($limit)->get();

        $counts = [];
        $sessionCounts = [];
        if ($users->isNotEmpty()) {
            $ids = $users->pluck('id');
            $counts = Room::query()
                ->selectRaw('owner_id, COUNT(*) as aggregate')
                ->whereIn('owner_id', $ids)->groupBy('owner_id')
                ->pluck('aggregate', 'owner_id')->all();
            $sessionCounts = AuthSession::query()
                ->selectRaw('user_id, COUNT(*) as aggregate')
                ->whereIn('user_id', $ids)->where('expires_at_ms', '>', $now)
                ->groupBy('user_id')->pluck('aggregate', 'user_id')->all();
        }

        $items = $users->map(fn (User $u) => $this->presentAdminUser(
            $u,
            (int) ($counts[$u->id] ?? 0),
            (int) ($sessionCounts[$u->id] ?? 0),
        ))->all();

        return ['items' => $items, 'total' => $total];
    }

    public function presentAdminUser(User $u, ?int $roomsCount = null, ?int $sessionsCount = null): array
    {
        $now = Mas::nowMs();

        return [
            'id' => $u->id,
            'username' => $u->username,
            'account_name' => $u->account_name,
            'job' => $u->job,
            'age' => $u->age,
            'role' => $u->role,
            'is_active' => (bool) $u->is_active,
            'rooms_count' => $roomsCount ?? Room::query()->where('owner_id', $u->id)->count(),
            'storage_used_bytes' => (int) $u->storage_used_bytes,
            'created_at_ms' => (int) $u->created_at_ms,
            'last_login_at_ms' => (int) $u->last_login_at_ms,
            'profile_completed' => (bool) $u->profile_completed,
            'timezone' => $u->timezone,
            'calendar' => $u->calendar,
            'locale' => $u->locale ?: 'fa',
            'failed_login_count' => (int) $u->failed_login_count,
            'locked_until_ms' => (int) $u->locked_until_ms,
            'is_locked' => (int) $u->locked_until_ms > $now,
            'has_recovery_code' => ! empty($u->recovery_code_hash),
            'active_sessions_count' => $sessionsCount ?? AuthSession::query()
                ->where('user_id', $u->id)->where('expires_at_ms', '>', $now)->count(),
            'quotas' => [
                'max_rooms_override' => $u->max_rooms_override,
                'max_storage_mb_override' => $u->max_storage_mb_override,
                'max_room_capacity_override' => $u->max_room_capacity_override,
                'effective' => $this->quotas->summaryForUser($u),
            ],
        ];
    }

    public function userDetail(int $userId): array
    {
        $user = User::query()->find($userId) ?? throw new NotFoundError('کاربر یافت نشد.');
        $rooms = Room::query()->where('owner_id', $user->id)->orderByDesc('id')->limit(50)->get()
            ->map(fn (Room $r) => $this->presentAdminRoom($r))->all();
        $recentLogs = AuditLog::query()->where('actor_user_id', $user->id)->orderByDesc('id')->limit(30)->get();

        return [
            'user' => $this->presentAdminUser($user),
            'rooms' => $rooms,
            'sessions' => $this->listUserSessions($userId),
            'recent_audit_logs' => $recentLogs->map(fn (AuditLog $l) => \App\Presenters\MasPresenter::auditLog($l))->all(),
        ];
    }

    public static function toggleUserActive(int $targetUserId, User $admin, string $ip = ''): bool
    {
        $user = User::query()->find($targetUserId) ?? throw new NotFoundError('کاربر یافت نشد.');

        return app(self::class)->updateUser(
            $targetUserId,
            ['is_active' => ! $user->is_active],
            $admin,
            $ip,
        )['is_active'];
    }

    /** @param array<string, mixed> $data */
    public function createUser(array $data, User $admin, string $ip = ''): array
    {
        $role = in_array($data['role'] ?? 'user', ['user', 'admin'], true) ? $data['role'] : 'user';
        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new ValidationAppError('رمز عبور باید بین ۸ تا ۱۲۸ کاراکتر باشد.');
        }
        $user = $this->authService->register(
            username: (string) ($data['username'] ?? ''),
            password: $password,
            accountName: (string) ($data['account_name'] ?? ''),
            age: isset($data['age']) ? (int) $data['age'] : null,
            job: (string) ($data['job'] ?? ''),
            timezone: (string) ($data['timezone'] ?? 'Asia/Tehran'),
            calendar: (string) ($data['calendar'] ?? 'jalali'),
            ip: '', // ساخت توسط مدیر سهمیهٔ IP ثبت‌نام عمومی را مصرف نمی‌کند
            locale: (string) ($data['locale'] ?? 'fa'),
        );
        $user->role = $role;
        $user->profile_completed = (bool) ($data['profile_completed'] ?? true);
        $this->applyQuotaOverrides($user, $data);
        $user->save();

        AuditLogger::log(
            'admin_user_created',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $user->id,
            detail: ['username' => $user->username, 'role' => $role],
            ip: $ip,
        );

        return $this->presentAdminUser($user, 0, 0);
    }

    /** @param array<string, mixed> $data */
    public function updateUser(int $targetUserId, array $data, User $admin, string $ip = ''): array
    {
        return DB::transaction(function () use ($targetUserId, $data, $admin, $ip) {
            $user = User::query()->lockForUpdate()->find($targetUserId)
                ?? throw new NotFoundError('کاربر یافت نشد.');
            $isSelf = $user->id === $admin->id;
            $changes = [];

            if (array_key_exists('is_active', $data)) {
                $newActive = (bool) $data['is_active'];
                if ($isSelf && ! $newActive) {
                    throw new ValidationAppError('امکان غیرفعال کردن حساب کاربری خودتان وجود ندارد.');
                }
                if (! $newActive && $user->role === 'admin' && $user->is_active) {
                    $this->assertNotLastActiveAdmin($user);
                }
                if ($user->is_active !== $newActive) {
                    $user->is_active = $newActive;
                    $changes['is_active'] = $newActive;
                    if (! $newActive) {
                        AuthSession::query()->where('user_id', $user->id)->delete();
                    }
                }
            }

            if (array_key_exists('role', $data) && $data['role'] !== null) {
                $newRole = (string) $data['role'];
                if (! in_array($newRole, ['user', 'admin'], true)) {
                    throw new ValidationAppError('نقش کاربر نامعتبر است.');
                }
                if ($isSelf && $newRole !== 'admin') {
                    throw new ValidationAppError('امکان تغییر نقش مدیریتی حساب خودتان وجود ندارد.');
                }
                if ($newRole !== 'admin' && $user->role === 'admin' && $user->is_active) {
                    $this->assertNotLastActiveAdmin($user);
                }
                if ($user->role !== $newRole) {
                    $user->role = $newRole;
                    $changes['role'] = $newRole;
                }
            }

            $locale = isset($data['locale']) && in_array($data['locale'], Mas::SUPPORTED_LOCALES, true)
                ? $data['locale']
                : Mas::normalizeLocale((string) ($user->locale ?: 'fa'));
            foreach (['account_name' => 120, 'job' => 120] as $field => $max) {
                if (array_key_exists($field, $data) && $data[$field] !== null) {
                    $val = Mas::normalizeText((string) $data[$field], $locale);
                    if (mb_strlen($val) > $max) {
                        throw new ValidationAppError('طول مقدار واردشده بیش از حد مجاز است.');
                    }
                    $user->{$field} = $val;
                    $changes[$field] = true;
                }
            }
            if (array_key_exists('age', $data)) {
                $user->age = $data['age'] !== null && $data['age'] !== '' ? (int) $data['age'] : null;
            }
            if (! empty($data['timezone']) && in_array($data['timezone'], timezone_identifiers_list(), true)) {
                $user->timezone = $data['timezone'];
            }
            if (! empty($data['calendar']) && in_array($data['calendar'], ['jalali', 'gregorian', 'hijri'], true)) {
                $user->calendar = $data['calendar'];
            }
            $user->locale = $locale;
            $this->applyQuotaOverrides($user, $data);
            $user->updated_at_ms = Mas::nowMs();
            $user->version += 1;
            $user->save();

            AuditLogger::log(
                'admin_user_updated',
                actorUserId: $admin->id,
                actorUsername: $admin->username,
                severity: 'warning',
                targetType: 'user',
                targetId: (string) $user->id,
                    detail: ['changes' => array_values(array_unique(array_merge(
                        array_keys($changes),
                        array_intersect(['max_rooms_override', 'max_storage_mb_override', 'max_room_capacity_override'], array_keys($data)),
                    )))],
                ip: $ip,
            );

            return $this->presentAdminUser($user);
        });
    }

    /** @param array<string, mixed> $data */
    private function applyQuotaOverrides(User $user, array $data): void
    {
        $map = [
            'max_rooms_override' => [1, 10000],
            'max_storage_mb_override' => [1, 1048576],
            'max_room_capacity_override' => [1, 1000],
        ];
        foreach ($map as $field => [$min, $max]) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $val = $data[$field];
            if ($val === null || $val === '') {
                $user->{$field} = null;
                continue;
            }
            if (! is_numeric($val) || (int) $val < $min || (int) $val > $max) {
                throw new ValidationAppError("سهمیهٔ {$field} باید بین {$min} تا {$max} یا خالی (پیش‌فرض سایت) باشد.");
            }
            $user->{$field} = (int) $val;
        }
    }

    private function assertNotLastActiveAdmin(User $target): void
    {
        $otherAdmins = User::query()
            ->where('role', 'admin')->where('is_active', true)
            ->where('id', '!=', $target->id)->count();
        if ($otherAdmins === 0) {
            throw new ValidationAppError('حداقل یک مدیر فعال باید در سامانه باقی بماند.');
        }
    }

    public function deleteUser(int $targetUserId, User $admin, string $ip = ''): void
    {
        if ($targetUserId === $admin->id) {
            throw new ValidationAppError('امکان حذف حساب کاربری خودتان از پنل مدیریت وجود ندارد.');
        }
        $target = User::query()->find($targetUserId) ?? throw new NotFoundError('کاربر یافت نشد.');
        if ($target->role === 'admin' && $target->is_active) {
            $this->assertNotLastActiveAdmin($target);
        }

        $this->purgeUser($target, $admin, $ip, 'admin_user_deleted');
    }

    /** حذف کامل کاربر به همراه تمام اتاق‌ها و فایل‌هایش (برای مدیر و حذف حساب توسط خود کاربر). */
    public function purgeUser(User $target, User $actor, string $ip = '', string $action = 'user_deleted'): void
    {
        $roomIds = Room::query()->where('owner_id', $target->id)->pluck('id')->all();
        foreach ($roomIds as $roomId) {
            $room = Room::query()->find($roomId);
            if ($room) {
                $this->roomService->deleteRoom($room, $actor, $ip);
            }
        }
        DB::transaction(function () use ($target, $actor, $ip, $action) {
            AuthSession::query()->where('user_id', $target->id)->delete();
            AuditLogger::log(
                $action,
                actorUserId: $actor->id,
                actorUsername: $actor->username,
                severity: 'warning',
                targetType: 'user',
                targetId: (string) $target->id,
                detail: ['deleted_username' => $target->username],
                ip: $ip,
            );
            $target->delete();
        });
    }

    /** @return array{user: array<string, mixed>, temporary_password: ?string} */
    public function resetUserPassword(int $targetUserId, ?string $newPassword, User $admin, string $ip = ''): array
    {
        $user = User::query()->find($targetUserId) ?? throw new NotFoundError('کاربر یافت نشد.');
        $generated = null;
        if ($newPassword === null || $newPassword === '') {
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#';
            $raw = '';
            for ($i = 0; $i < 16; $i++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $generated = $raw;
            $newPassword = $raw;
        }
        if (strlen($newPassword) < 8 || strlen($newPassword) > 128) {
            throw new ValidationAppError('رمز عبور جدید باید بین ۸ تا ۱۲۸ کاراکتر باشد.');
        }

        $user->password_hash = $this->security->hashPassword($newPassword);
        $user->recovery_code_hash = null;
        $user->failed_login_count = 0;
        $user->locked_until_ms = 0;
        $user->updated_at_ms = Mas::nowMs();
        $user->save();
        AuthSession::query()->where('user_id', $user->id)->delete();

        AuditLogger::log(
            'admin_password_reset',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'security',
            targetType: 'user',
            targetId: (string) $user->id,
            detail: ['generated' => $generated !== null],
            ip: $ip,
        );

        return [
            'user' => $this->presentAdminUser($user, null, 0),
            'temporary_password' => $generated,
        ];
    }

    public function unlockUser(int $targetUserId, User $admin, string $ip = ''): array
    {
        $user = User::query()->find($targetUserId) ?? throw new NotFoundError('کاربر یافت نشد.');
        $user->failed_login_count = 0;
        $user->locked_until_ms = 0;
        $user->updated_at_ms = Mas::nowMs();
        $user->save();
        RateLimiter::reset('login:user:'.$user->username_key);

        AuditLogger::log(
            'admin_user_unlocked',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $user->id,
            ip: $ip,
        );

        return $this->presentAdminUser($user);
    }

    public function listUserSessions(int $userId, ?string $currentRawToken = null): array
    {
        $now = Mas::nowMs();
        $currentHash = $currentRawToken ? $this->security->hashToken($currentRawToken) : null;

        return AuthSession::query()
            ->where('user_id', $userId)
            ->where('expires_at_ms', '>', $now)
            ->orderByDesc('last_seen_at_ms')
            ->get()
            ->map(function (AuthSession $s) use ($now, $currentHash) {
                return [
                    'id' => $s->id,
                    'ip' => $s->ip,
                    'device' => UserPreferencesService::describeUserAgent((string) $s->user_agent),
                    'created_at_ms' => (int) $s->created_at_ms,
                    'last_seen_at_ms' => (int) $s->last_seen_at_ms,
                    'expires_at_ms' => (int) $s->expires_at_ms,
                    'is_current' => $currentHash !== null && hash_equals($s->token_hash, $currentHash),
                    'is_expired' => $s->expires_at_ms <= $now,
                ];
            })->all();
    }

    public function revokeSession(int $userId, int $sessionId, User $actor, string $ip = ''): void
    {
        $session = AuthSession::query()->where('id', $sessionId)->where('user_id', $userId)->first()
            ?? throw new NotFoundError('نشست مورد نظر یافت نشد.');
        $session->delete();
        AuditLogger::log(
            'session_revoked',
            actorUserId: $actor->id,
            actorUsername: $actor->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $userId,
            detail: ['session_id' => $sessionId],
            ip: $ip,
        );
    }

    public function revokeAllUserSessions(int $userId, User $actor, string $ip = ''): int
    {
        $count = AuthSession::query()->where('user_id', $userId)->delete();
        AuditLogger::log(
            'admin_sessions_revoked_all',
            actorUserId: $actor->id,
            actorUsername: $actor->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $userId,
            detail: ['revoked_count' => $count],
            ip: $ip,
        );

        return $count;
    }

    /** @return list<array<string, mixed>> */
    public static function listRooms(int $limit = 50, int $offset = 0): array
    {
        return app(self::class)->searchRooms(limit: $limit, offset: $offset)['items'];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function searchRooms(
        int $limit = 50,
        int $offset = 0,
        ?string $q = null,
        ?string $mode = null,
        ?bool $running = null,
        ?bool $publicEnabled = null,
    ): array {
        $query = Room::query()->with('owner');
        if ($q !== null && trim($q) !== '') {
            $term = trim($q);
            $query->where(function (Builder $w) use ($term) {
                $w->where('name', 'like', '%'.$term.'%')
                    ->orWhereHas('owner', fn (Builder $u) => $u->where('username', 'like', '%'.$term.'%')
                        ->orWhere('account_name', 'like', '%'.$term.'%'));
                if (ctype_digit($term)) {
                    $w->orWhere('id', (int) $term);
                }
            });
        }
        if ($mode !== null && in_array($mode, RoomModeService::MODES, true)) {
            $query->where('room_mode', $mode);
        }
        if ($publicEnabled !== null) {
            $query->where('public_enabled', $publicEnabled);
        }
        if ($running !== null) {
            $query->whereHas('state', fn (Builder $s) => $s->where('running', $running));
        }

        $total = (clone $query)->count();
        $rooms = $query->orderByDesc('id')->offset($offset)->limit($limit)->get();
        $counts = [];
        $runningMap = [];
        if ($rooms->isNotEmpty()) {
            $ids = $rooms->pluck('id');
            $counts = Speaker::query()->selectRaw('room_id, COUNT(*) as aggregate')
                ->whereIn('room_id', $ids)->groupBy('room_id')->pluck('aggregate', 'room_id')->all();
            $runningMap = RoomState::query()->whereIn('room_id', $ids)->pluck('running', 'room_id')->all();
        }

        $items = $rooms->map(fn (Room $r) => $this->presentAdminRoom(
            $r,
            (int) ($counts[$r->id] ?? 0),
            (bool) ($runningMap[$r->id] ?? false),
        ))->all();

        return ['items' => $items, 'total' => $total];
    }

    public function presentAdminRoom(Room $r, ?int $speakersCount = null, ?bool $running = null): array
    {
        if (! $r->relationLoaded('owner')) {
            $r->load('owner');
        }

        return [
            'id' => $r->id,
            'owner_id' => $r->owner_id,
            'owner_username' => $r->owner?->username ?? '—',
            'name' => $r->name,
            'capacity' => (int) $r->capacity,
            'speakers_count' => $speakersCount ?? Speaker::query()->where('room_id', $r->id)->count(),
            'storage_used_bytes' => (int) $r->storage_used_bytes,
            'created_at_ms' => (int) $r->created_at_ms,
            'updated_at_ms' => (int) $r->updated_at_ms,
            'room_mode' => $r->room_mode ?: 'custom',
            'public_enabled' => (bool) $r->public_enabled,
            'public_token' => $r->public_enabled ? $r->public_token : null,
            'running' => $running ?? (bool) RoomState::query()->where('room_id', $r->id)->value('running'),
            'screen_share_active' => (bool) $r->screen_share_active,
            'recording_enabled' => (bool) $r->recording_enabled,
            'speaker_mode_enabled' => (bool) $r->speaker_mode_enabled,
        ];
    }

    public function stopRoom(int $roomId, User $admin, string $ip = ''): array
    {
        $room = Room::query()->find($roomId) ?? throw new NotFoundError('اتاق یافت نشد.');
        $this->timerService->handleAction($room, 'pause');
        if ($room->screen_share_active) {
            $this->screenShare->stop($room, actor: $admin);
        }
        AuditLogger::log(
            'admin_room_stopped',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'room',
            targetId: (string) $room->id,
            ip: $ip,
        );

        return $this->presentAdminRoom($room->refresh());
    }

    public function setRoomPublic(int $roomId, bool $enabled, User $admin, string $ip = ''): array
    {
        $room = Room::query()->find($roomId) ?? throw new NotFoundError('اتاق یافت نشد.');
        if ($enabled && ! $room->public_token) {
            $this->roomService->rotatePublicToken($room);
        } else {
            $room->public_enabled = $enabled;
            if (! $enabled && $room->screen_share_active) {
                $this->screenShare->stop($room, actor: $admin);
            }
            $room->save();
        }
        AuditLogger::log(
            'admin_room_public_toggled',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'room',
            targetId: (string) $room->id,
            detail: ['public_enabled' => $enabled],
            ip: $ip,
        );

        return $this->presentAdminRoom($room->refresh());
    }

    public function deleteRoom(int $roomId, User $admin, string $ip = ''): void
    {
        $room = Room::query()->find($roomId) ?? throw new NotFoundError('اتاق یافت نشد.');
        $this->roomService->deleteRoom($room, $admin, $ip);
    }

    /** @return list<AuditLog> */
    public static function listAuditLogs(int $limit = 100, int $offset = 0): array
    {
        return app(self::class)->searchAuditLogs(limit: $limit, offset: $offset)['items'];
    }

    /** @return array{items: list<AuditLog>, total: int, actions: list<string>} */
    public function searchAuditLogs(
        int $limit = 100,
        int $offset = 0,
        ?string $action = null,
        ?string $severity = null,
        ?string $actor = null,
        ?string $targetType = null,
        ?int $fromMs = null,
        ?int $toMs = null,
        ?string $q = null,
    ): array {
        $query = AuditLog::query();
        if ($action !== null && $action !== '') {
            $query->where('action', $action);
        }
        if ($severity !== null && in_array($severity, ['info', 'warning', 'error', 'security'], true)) {
            $query->where('severity', $severity);
        }
        if ($actor !== null && trim($actor) !== '') {
            $term = trim($actor);
            $query->where(function (Builder $w) use ($term) {
                $w->where('actor_username', 'like', '%'.$term.'%');
                if (ctype_digit($term)) {
                    $w->orWhere('actor_user_id', (int) $term);
                }
            });
        }
        if ($targetType !== null && $targetType !== '') {
            $query->where('target_type', $targetType);
        }
        if ($fromMs !== null && $fromMs > 0) {
            $query->where('created_at_ms', '>=', $fromMs);
        }
        if ($toMs !== null && $toMs > 0) {
            $query->where('created_at_ms', '<=', $toMs);
        }
        if ($q !== null && trim($q) !== '') {
            $term = trim($q);
            $query->where(function (Builder $w) use ($term) {
                $w->where('detail', 'like', '%'.$term.'%')
                    ->orWhere('target_id', $term)
                    ->orWhere('ip', 'like', '%'.$term.'%');
            });
        }

        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->offset($offset)->limit($limit)->get()->all();
        $actions = AuditLog::query()->distinct()->orderBy('action')->limit(200)->pluck('action')->all();

        return ['items' => $items, 'total' => $total, 'actions' => $actions];
    }
}
