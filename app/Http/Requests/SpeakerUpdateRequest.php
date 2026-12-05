<?php

namespace App\Http\Requests;

use App\Support\Mas;
use Illuminate\Validation\Rule;

class SpeakerUpdateRequest extends MasFormRequest
{
    protected function prepareForValidation(): void
    {
        $user = $this->attributes->get('mas_user');
        $locale = Mas::normalizeLocale((string) ($user->locale ?? app()->getLocale()), 'fa');
        $this->merge([
            'name' => Mas::normalizeText((string) $this->input('name', ''), $locale),
            'description' => Mas::normalizeText((string) $this->input('description', ''), $locale),
            'slogan' => $this->has('slogan') ? Mas::normalizeText((string) $this->input('slogan', ''), $locale) : null,
            'side' => $this->has('side') ? (string) $this->input('side', '') : null,
            'gender' => strtolower(trim((string) $this->input('gender', ''))),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:120'],
            'gender' => ['nullable', Rule::in(['', 'male', 'female', 'other'])],
            'age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'description' => ['nullable', 'string', 'max:20000'],
            'speaking_seconds' => ['nullable', 'integer', 'min:10', 'max:86400'],
            'side' => ['nullable', 'string', 'max:32'],
            'slogan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
