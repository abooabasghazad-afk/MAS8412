<?php

namespace App\Services;

use App\Models\Room;
use App\Models\User;
use App\Support\Settings;

/**
 * سهمیه‌های مؤثر هر کاربر: ابتدا override اختصاصی مدیر برای کاربر، سپس مقدار
 * پیش‌فرض پنل مدیریت (site_settings) و در نهایت متغیرهای محیطی config/mas.php.
 */
class QuotaService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SiteSettings $siteSettings,
    ) {
    }

    public function maxRoomsForUser(User $user): int
    {
        if ($user->max_rooms_override !== null && $user->max_rooms_override > 0) {
            return (int) $user->max_rooms_override;
        }

        return max(1, (int) $this->siteSettings->get(
            'default_max_rooms_per_user',
            (int) $this->settings->get('max_rooms_per_user', 50),
        ));
    }

    public function maxUserStorageBytes(User $user): int
    {
        if ($user->max_storage_mb_override !== null && $user->max_storage_mb_override > 0) {
            return (int) $user->max_storage_mb_override * 1024 * 1024;
        }
        $mb = (int) $this->siteSettings->get(
            'default_max_user_storage_mb',
            (int) $this->settings->get('max_user_storage_mb', 10240),
        );

        return max(1, $mb) * 1024 * 1024;
    }

    public function minRoomCapacity(): int
    {
        return max(1, (int) $this->settings->get('min_room_capacity', 1));
    }

    public function maxRoomCapacity(?User $user = null): int
    {
        if ($user && $user->max_room_capacity_override !== null && $user->max_room_capacity_override > 0) {
            return max($this->minRoomCapacity(), min(1000, (int) $user->max_room_capacity_override));
        }
        $configured = (int) $this->siteSettings->get(
            'default_max_room_capacity',
            (int) $this->settings->get('max_room_capacity', 100),
        );

        return max($this->minRoomCapacity(), min(1000, $configured));
    }

    public function maxRoomStorageBytes(?User $owner = null): int
    {
        $mb = (int) $this->siteSettings->get(
            'default_max_room_storage_mb',
            (int) $this->settings->get('max_room_storage_mb', 2048),
        );
        $roomBytes = max($this->maxUploadMb(), $mb) * 1024 * 1024;
        if ($owner) {
            return min($roomBytes, $this->maxUserStorageBytes($owner));
        }

        return $roomBytes;
    }

    public function maxUploadMb(): int
    {
        $hardCap = max(1, (int) $this->settings->get('max_upload_mb', 50));
        $runtime = $this->siteSettings->get('max_upload_mb');

        return $runtime !== null ? max(1, min($hardCap, (int) $runtime)) : $hardCap;
    }

    public function maxUploadBytes(): int
    {
        return $this->maxUploadMb() * 1024 * 1024;
    }

    public function summaryForUser(User $user): array
    {
        $roomsCount = Room::query()->where('owner_id', $user->id)->count();
        $maxRooms = $this->maxRoomsForUser($user);
        $maxStorage = $this->maxUserStorageBytes($user);

        return [
            'rooms_used' => $roomsCount,
            'max_rooms' => $maxRooms,
            'storage_used_bytes' => (int) $user->storage_used_bytes,
            'max_storage_bytes' => $maxStorage,
            'max_room_storage_bytes' => $this->maxRoomStorageBytes($user),
            'min_room_capacity' => $this->minRoomCapacity(),
            'max_room_capacity' => $this->maxRoomCapacity($user),
            'max_upload_bytes' => $this->maxUploadBytes(),
            'max_upload_mb' => $this->maxUploadMb(),
            'is_customized' => $user->max_rooms_override !== null
                || $user->max_storage_mb_override !== null
                || $user->max_room_capacity_override !== null,
        ];
    }
}
