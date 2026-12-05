<?php

namespace App\Http\Requests;

use App\Services\RoomModeService;
use App\Support\Mas;
use Illuminate\Validation\Rule;

class RoomStoreRequest extends MasFormRequest
{
    protected function prepareForValidation(): void
    {
        $user = $this->attributes->get('mas_user');
        $locale = Mas::normalizeLocale(
            (string) ($this->input('locale') ?: ($user->locale ?? app()->getLocale())),
            'fa',
        );
        $this->merge([
            'name' => Mas::normalizeText((string) $this->input('name', ''), $locale),
            'description' => Mas::normalizeText((string) $this->input('description', ''), $locale),
        ]);
    }

    public function rules(): array
    {
        return [
            // سقف اسکیما ۱۰۰۰ است؛ بازهٔ واقعی سرور در RoomService::validateCapacity اعمال می‌شود (B-05).
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'description' => ['nullable', 'string', 'max:20000'],
            'recording_enabled' => ['nullable', 'boolean'],
            'live_files_enabled' => ['nullable', 'boolean'],
            'speaker_mode_enabled' => ['nullable', 'boolean'],
            'speaker_uploads_enabled' => ['nullable', 'boolean'],
            'timing_mode' => ['nullable', Rule::in(['global', 'individual'])],
            'global_seconds' => ['nullable', 'integer', 'min:10', 'max:86400'],
            'order_mode' => ['nullable', Rule::in(['manual', 'alpha', 'age'])],
            'public_enabled' => ['nullable', 'boolean'],
            'room_mode' => ['nullable', Rule::in(RoomModeService::MODES)],
            'mode_settings' => ['nullable', 'array'],
            'locale' => ['nullable', Rule::in(Mas::SUPPORTED_LOCALES)],
            'screen_share_enabled' => ['nullable', 'boolean'],
            'speaker_screen_share_enabled' => ['nullable', 'boolean'],
        ];
    }
}
