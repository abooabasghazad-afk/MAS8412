<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SpeakerImportRequest extends MasFormRequest
{
    public function rules(): array
    {
        return [
            'speakers' => ['required', 'array', 'min:1', 'max:100'],
            'speakers.*' => ['required', 'array:name,gender,age,description,speaking_seconds'],
            'speakers.*.name' => ['required', 'string', 'max:120'],
            'speakers.*.gender' => ['nullable', Rule::in(['', 'male', 'female', 'other'])],
            'speakers.*.age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'speakers.*.description' => ['nullable', 'string', 'max:4000'],
            'speakers.*.speaking_seconds' => ['nullable', 'integer', 'min:10', 'max:86400'],
        ];
    }
}
