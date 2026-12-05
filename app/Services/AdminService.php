<?php

namespace App\Services;

use App\Exceptions\NotFoundError;
use App\Exceptions\ValidationAppError;
use App\Models\AuditLog;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\SpeechFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** معادل admin_service.py — آمار و فهرست‌های پنل مدیریت. */
class AdminService
{
    /** @return array<string, int> */
    public static function stats(): array
    {
        return [
            'users_count' => User::query()->count(),
            'rooms_count' => Room::query()->count(),
            'recordings_count' => SpeechFile::query()->where('upload_type', 'recording')->count(),
            'total_storage_bytes' => (int) Room::query()->sum('storage_used_bytes'),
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
        return DB::transaction(function () use ($targetUserId, $admin, $ip): bool {
            $admins = User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            if (! $admins->contains(fn ($item) => $item->id === $admin->id && $item->is_active)) {
                throw new ValidationAppError('دسترسی مدیر تغییر کرده است.');
            }
            if ($targetUserId === $admin->id) {
                throw new ValidationAppError('امکان غیرفعال کردن حساب کاربری خودتان وجود ندارد.');
            }
            $user = User::query()->whereKey($targetUserId)->lockForUpdate()->first();
            if (! $user) {
                throw new NotFoundError('کاربر یافت نشد.');
            }
            $user->is_active = ! $user->is_active;
            $user->save();
            AuditLogger::log(
                'admin_toggle_user_active', actorUserId: $admin->id, actorUsername: $admin->username,
                severity: 'warning', targetType: 'user', targetId: (string) $user->id,
                detail: ['is_active' => $user->is_active], ip: $ip,
            );

            return $user->is_active;
        }, 3);
    }

    public static function changeRole(int $targetId, string $role, User $actor, string $ip = ''): void
    {
        if (! in_array($role, ['user', 'admin'], true)) {
            throw new ValidationAppError('نقش نامعتبر است.');
        }
        DB::transaction(function () use ($targetId, $role, $actor, $ip): void {
            $admins = User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            if (! $admins->contains(fn ($admin) => $admin->id === $actor->id && $admin->is_active)) {
                throw new ValidationAppError('دسترسی مدیر تغییر کرده است.');
            }
            if ($targetId === $actor->id) {
                throw new ValidationAppError('امکان تغییر نقش حساب خودتان وجود ندارد.');
            }
            $target = User::query()->whereKey($targetId)->lockForUpdate()->first();
            if (! $target) {
                throw new NotFoundError('کاربر یافت نشد.');
            }
            $old = $target->role;
            $target->role = $role;
            $target->save();
            AuditLogger::log('admin_change_role', actorUserId: $actor->id, actorUsername: $actor->username,
                severity: 'warning', targetType: 'user', targetId: (string) $target->id,
                detail: ['old_role' => $old, 'new_role' => $role], ip: $ip);
        }, 3);
    }

    public static function deleteUser(int $targetId, User $actor, RoomService $rooms, string $ip = ''): void
    {
        DB::transaction(function () use ($targetId, $actor, $rooms, $ip): void {
            $admins = User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            if (! $admins->contains(fn ($admin) => $admin->id === $actor->id && $admin->is_active)) {
                throw new ValidationAppError('دسترسی مدیر تغییر کرده است.');
            }
            if ($targetId === $actor->id) {
                throw new ValidationAppError('امکان حذف حساب خودتان وجود ندارد.');
            }
            $target = User::query()->whereKey($targetId)->lockForUpdate()->first();
            if (! $target) {
                throw new NotFoundError('کاربر یافت نشد.');
            }
            // Use the existing cleanup path so stored objects and recording chunks are queued for deletion.
            foreach (Room::query()->where('owner_id', $target->id)->orderBy('id')->get() as $room) {
                $rooms->deleteRoom($room, $actor, $ip);
            }
            AuditLogger::log('admin_delete_user', actorUserId: $actor->id, actorUsername: $actor->username,
                severity: 'warning', targetType: 'user', targetId: (string) $target->id,
                detail: ['username' => $target->username], ip: $ip);
            $target->delete();
        }, 3);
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
                'created_at_ms' => $r->created_at_ms,
            ];
        }

        return $results;
    }

    /** @return list<AuditLog> */
    public static function listAuditLogs(int $limit = 100, int $offset = 0): array
    {
        return AuditLog::query()->orderByDesc('id')->offset($offset)->limit($limit)->get()->all();
    }
}
