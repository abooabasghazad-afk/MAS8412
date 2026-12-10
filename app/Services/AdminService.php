<?php

namespace App\Services;

use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\AuditLog;
use App\Models\Room;
use App\Models\SpeechFile;
use App\Models\Speaker;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Mas;
use App\Support\SiteConfig;

/** معادل admin_service.py — آمار و فهرست‌های پنل مدیریت. */
class AdminService
{
    /** @return array<string, int|float> */
    public static function stats(): array
    {
        $now = Mas::nowMs();
        $dayAgo = $now - 86400000;

        return [
            'users_count' => User::query()->count(),
            'rooms_count' => Room::query()->count(),
            'recordings_count' => SpeechFile::query()->where('upload_type', 'recording')->count(),
            'total_storage_bytes' => (int) Room::query()->sum('storage_used_bytes'),
            'active_users_24h' => User::query()->where('last_login_at_ms', '>=', $dayAgo)->count(),
            'active_rooms' => Room::query()
                ->whereHas('state', fn ($q) => $q->where('running', true))
                ->count(),
            'total_speakers' => Speaker::query()->count(),
            'files_count' => SpeechFile::query()->count(),
            'open_tickets' => SupportTicket::query()->where('status', '!=', 'closed')->count(),
            'storage_quota_bytes' => (int) User::query()->sum('storage_used_bytes'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function listUsers(int $limit = 50, int $offset = 0): array
    {
        $users = User::query()->orderByDesc('id')->offset($offset)->limit($limit)->get();
        $counts = [];
        if ($users->isNotEmpty()) {
            $counts = Room::query()
                ->selectRaw('owner_id, COUNT(*) as aggregate')
                ->whereIn('owner_id', $users->pluck('id'))
                ->groupBy('owner_id')
                ->pluck('aggregate', 'owner_id')
                ->all();
        }
        $results = [];
        foreach ($users as $u) {
            $results[] = [
                'id' => $u->id,
                'username' => $u->username,
                'account_name' => $u->account_name,
                'job' => $u->job,
                'age' => $u->age,
                'preferred_language' => $u->preferred_language ?? 'fa',
                'role' => $u->role,
                'is_active' => $u->is_active,
                'rooms_count' => (int) ($counts[$u->id] ?? 0),
                'storage_used_bytes' => $u->storage_used_bytes,
                'created_at_ms' => $u->created_at_ms,
                'last_login_at_ms' => $u->last_login_at_ms,
            ];
        }

        return $results;
    }

    public static function toggleUserActive(int $targetUserId, User $admin, string $ip = ''): bool
    {
        if ($targetUserId === $admin->id) {
            throw new ValidationAppError('امکان غیرفعال کردن حساب کاربری خودتان وجود ندارد.');
        }
        $user = User::query()->find($targetUserId);
        if (! $user) {
            throw new NotFoundError('کاربر یافت نشد.');
        }
        $user->is_active = ! $user->is_active;
        $user->save();

        AuditLogger::log(
            'admin_toggle_user_active',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $user->id,
            detail: ['is_active' => $user->is_active],
            ip: $ip,
        );

        return $user->is_active;
    }

    /** ویرایش اطلاعات پایهٔ کاربر از پنل مدیر. */
    public static function updateUser(int $targetUserId, array $data, User $admin, string $ip = ''): User
    {
        $user = User::query()->find($targetUserId);
        if (! $user) {
            throw new NotFoundError('کاربر یافت نشد.');
        }
        if (array_key_exists('account_name', $data)) {
            $user->account_name = Mas::normalizePersianText((string) $data['account_name']);
        }
        if (array_key_exists('job', $data)) {
            $user->job = Mas::normalizePersianText((string) $data['job']);
        }
        if (array_key_exists('age', $data) && $data['age'] !== null && $data['age'] !== '') {
            $age = (int) $data['age'];
            if ($age < 1 || $age > 120) {
                throw new ValidationAppError('سن باید بین ۱ تا ۱۲۰ باشد.');
            }
            $user->age = $age;
        }
        if (array_key_exists('is_active', $data)) {
            if ($targetUserId === $admin->id && ! (bool) $data['is_active']) {
                throw new ValidationAppError('امکان غیرفعال کردن حساب کاربری خودتان وجود ندارد.');
            }
            $user->is_active = (bool) $data['is_active'];
        }
        if (array_key_exists('role', $data) && in_array($data['role'], ['user', 'admin'], true)) {
            if ($targetUserId === $admin->id && $data['role'] !== 'admin') {
                throw new ValidationAppError('امکان حذف دسترسی مدیریت از حساب خودتان وجود ندارد.');
            }
            $user->role = $data['role'];
        }
        $user->updated_at_ms = Mas::nowMs();
        $user->save();

        AuditLogger::log(
            'admin_update_user',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'user',
            targetId: (string) $user->id,
            detail: ['fields' => array_keys($data)],
            ip: $ip,
        );

        return $user;
    }

    /** حذف کاربر به همراه اتاق‌ها و فایل‌هایش. */
    public static function deleteUser(int $targetUserId, User $admin, string $ip = ''): void
    {
        if ($targetUserId === $admin->id) {
            throw new ValidationAppError('امکان حذف حساب کاربری خودتان وجود ندارد.');
        }
        $user = User::query()->find($targetUserId);
        if (! $user) {
            throw new NotFoundError('کاربر یافت نشد.');
        }
        foreach (Room::query()->where('owner_id', $user->id)->pluck('id')->all() as $roomId) {
            self::deleteRoom((int) $roomId, $admin, $ip, 'admin_user_cascade');
        }
        $user->delete();

        AuditLogger::log(
            'admin_delete_user',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'critical',
            targetType: 'user',
            targetId: (string) $targetUserId,
            detail: [],
            ip: $ip,
        );
    }

    /** @return list<array<string, mixed>> */
    public static function listRooms(int $limit = 50, int $offset = 0): array
    {
        $rooms = Room::query()->with('owner')->orderByDesc('id')->offset($offset)->limit($limit)->get();
        $counts = [];
        if ($rooms->isNotEmpty()) {
            $counts = Speaker::query()
                ->selectRaw('room_id, COUNT(*) as aggregate')
                ->whereIn('room_id', $rooms->pluck('id'))
                ->groupBy('room_id')
                ->pluck('aggregate', 'room_id')
                ->all();
        }
        $results = [];
        foreach ($rooms as $r) {
            $results[] = [
                'id' => $r->id,
                'owner_id' => $r->owner_id,
                'owner_username' => $r->owner?->username ?? '—',
                'name' => $r->name,
                'capacity' => $r->capacity,
                'speakers_count' => (int) ($counts[$r->id] ?? 0),
                'storage_used_bytes' => $r->storage_used_bytes,
                'room_mode' => $r->room_mode ?? 'custom',
                'public_enabled' => (bool) $r->public_enabled,
                'created_at_ms' => $r->created_at_ms,
            ];
        }

        return $results;
    }

    /** ویرایش اتاق از پنل مدیر (نام، ظرفیت، حالت، وضعیت عمومی). */
    public static function updateRoom(int $roomId, array $data, User $admin, string $ip = ''): Room
    {
        $room = Room::query()->find($roomId);
        if (! $room) {
            throw new NotFoundError('اتاق مورد نظر یافت نشد.');
        }
        if (isset($data['name'])) {
            $name = trim((string) $data['name']);
            if ($name === '') {
                throw new ValidationAppError('نام اتاق نمی‌تواند خالی باشد.');
            }
            $room->name = Mas::normalizePersianText($name);
        }
        if (isset($data['capacity'])) {
            $capacity = (int) $data['capacity'];
            $max = (int) SiteConfig::get('max_room_capacity', 100);
            $min = (int) SiteConfig::get('min_room_capacity', 1);
            if ($capacity < $min || $capacity > $max) {
                throw new ValidationAppError("ظرفیت اتاق باید بین {$min} تا {$max} نفر باشد.");
            }
            $room->capacity = $capacity;
        }
        if (array_key_exists('public_enabled', $data)) {
            $room->public_enabled = (bool) $data['public_enabled'];
        }
        if (isset($data['room_mode']) && \App\Support\RoomModes::isValid((string) $data['room_mode'])) {
            $mode = (string) $data['room_mode'];
            $room->room_mode = $mode;
            // با تغییر حالت، تنظیمات پیش‌فرض همان حالت اعمال می‌شود (مقادیر سفارشی حفظ نمی‌شوند).
            $room->mode_config = \App\Support\RoomModes::normalizeConfig($mode, \App\Support\RoomModes::defaults($mode));
            $room->screen_share_enabled = \App\Support\RoomModes::ensureScreenShare(
                $mode,
                $room->mode_config,
                (bool) ($room->screen_share_enabled ?? false)
            );
        }
        $room->updated_at_ms = Mas::nowMs();
        $room->version += 1;
        $room->save();

        AuditLogger::log(
            'admin_update_room',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'room',
            targetId: (string) $room->id,
            detail: ['fields' => array_keys($data)],
            ip: $ip,
        );

        return $room;
    }

    /** حذف اتاق با پاک‌سازی فایل‌های ذخیره‌شده. */
    public static function deleteRoom(int $roomId, User $admin, string $ip = '', string $reason = 'admin'): void
    {
        $room = Room::query()->find($roomId);
        if (! $room) {
            throw new NotFoundError('اتاق مورد نظر یافت نشد.');
        }
        foreach (SpeechFile::query()->where('room_id', $room->id)->get() as $file) {
            \App\Models\CleanupQueue::enqueue($file->backend, $file->storage_key, $reason);
            $file->delete();
        }
        $room->delete();

        AuditLogger::log(
            'admin_delete_room',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'critical',
            targetType: 'room',
            targetId: (string) $roomId,
            detail: ['reason' => $reason],
            ip: $ip,
        );
    }

    /** @return list<array<string, mixed>> */
    public static function listFiles(int $limit = 100, int $offset = 0): array
    {
        $files = SpeechFile::query()->orderByDesc('id')->offset($offset)->limit($limit)->get();
        $results = [];
        foreach ($files as $f) {
            $results[] = [
                'id' => $f->id,
                'room_id' => $f->room_id,
                'speaker_id' => $f->speaker_id,
                'filename' => $f->filename,
                'content_type' => $f->content_type,
                'size_bytes' => $f->size_bytes,
                'upload_type' => $f->upload_type,
                'approval_status' => $f->approval_status,
                'created_at_ms' => $f->created_at_ms,
            ];
        }

        return $results;
    }

    /** حذف فایل از پنل مدیر. */
    public static function deleteFile(int $fileId, User $admin, string $ip = ''): void
    {
        $file = SpeechFile::query()->find($fileId);
        if (! $file) {
            throw new NotFoundError('فایل مورد نظر یافت نشد.');
        }
        \App\Models\CleanupQueue::enqueue($file->backend, $file->storage_key, 'admin_file_deleted');
        $room = Room::query()->find($file->room_id);
        if ($room) {
            $room->storage_used_bytes = max(0, $room->storage_used_bytes - $file->size_bytes);
            $room->save();
        }
        $file->delete();

        AuditLogger::log(
            'admin_delete_file',
            actorUserId: $admin->id,
            actorUsername: $admin->username,
            severity: 'warning',
            targetType: 'file',
            targetId: (string) $fileId,
            detail: [],
            ip: $ip,
        );
    }

    /** @return list<AuditLog> */
    public static function listAuditLogs(int $limit = 100, int $offset = 0): array
    {
        return AuditLog::query()->orderByDesc('id')->offset($offset)->limit($limit)->get()->all();
    }
}
