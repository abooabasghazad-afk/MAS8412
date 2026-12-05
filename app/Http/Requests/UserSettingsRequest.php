<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UserSettingsRequest extends MasFormRequest
{
    public function rules(): array
    {
        return [
            'preferred_language' => ['nullable', Rule::in(['fa', 'en', 'ar'])],
            'theme' => ['nullable', Rule::in(['light', 'dark', 'system'])],
            'notifications_enabled' => ['nullable', 'boolean'],
            'calendar' => ['nullable', Rule::in(['jalali', 'gregorian'])],
            'timezone' => ['nullable', 'string', 'max:64', Rule::in(timezone_identifiers_list())],
            'room_defaults' => ['nullable', 'array'],
            'room_defaults.capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'room_defaults.global_seconds' => ['nullable', 'integer', 'min:10', 'max:86400'],
            'room_defaults.timing_mode' => ['nullable', Rule::in(['global', 'individual'])],
            'room_defaults.order_mode' => ['nullable', Rule::in(['manual', 'alpha', 'age'])],
            'room_defaults.room_mode' => ['nullable', Rule::in(['debate', 'election', 'presentation', 'class', 'brainstorming', 'custom'])],
            'room_defaults.public_enabled' => ['nullable', 'boolean'],
            'room_defaults.recording_enabled' => ['nullable', 'boolean'],
            'room_defaults.live_files_enabled' => ['nullable', 'boolean'],
        ];
    }
}
