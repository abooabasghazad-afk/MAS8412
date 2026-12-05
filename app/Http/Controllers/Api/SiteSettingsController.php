<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Support\SiteConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** تنظیمات سایت — خواندن عمومی و ویرایش فقط توسط مدیر. */
class SiteSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['ok' => true, 'settings' => $this->normalized()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'registration_enabled' => ['nullable', 'boolean'],
            'support_enabled' => ['nullable', 'boolean'],
            'max_rooms_per_user' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'min_room_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_room_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_upload_mb' => ['nullable', 'integer', 'min:1', 'max:2048'],
            'max_room_storage_mb' => ['nullable', 'integer', 'min:1', 'max:1048576'],
            'max_user_storage_mb' => ['nullable', 'integer', 'min:1', 'max:1048576'],
            'max_room_name_length' => ['nullable', 'integer', 'min:10', 'max:500'],
            'max_description_length' => ['nullable', 'integer', 'min:100', 'max:20000'],
            'max_recording_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'api_max_per_minute' => ['nullable', 'integer', 'min:10', 'max:100000'],
            'default_language' => ['nullable', 'in:fa,en,ar'],
        ]);

        if (isset($data['min_room_capacity'], $data['max_room_capacity'])
            && (int) $data['min_room_capacity'] > (int) $data['max_room_capacity']) {
            throw new ValidationAppError('حداقل ظرفیت نمی‌تواند از حداکثر ظرفیت بزرگ‌تر باشد.');
        }
        if (isset($data['max_upload_mb'], $data['max_room_storage_mb'])
            && (int) $data['max_upload_mb'] > (int) $data['max_room_storage_mb']) {
            throw new ValidationAppError('سقف حجم فایل نمی‌تواند از فضای ذخیره‌سازی اتاق بیشتر باشد.');
        }

        SiteConfig::set($data);

        return response()->json([
            'ok' => true,
            'message' => 'تنظیمات سایت ذخیره شد.',
            'settings' => $this->normalized(),
        ]);
    }

    /** @return array<string, mixed> */
    private function normalized(): array
    {
        $settings = [];
        foreach (array_keys(SiteConfig::EDITABLE) as $key) {
            $settings[$key] = SiteConfig::get($key);
        }

        return $settings;
    }
}
