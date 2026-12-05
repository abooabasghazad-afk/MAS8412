<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class TimerActionRequest extends MasFormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in([
                'start', 'pause', 'resume', 'finish', 'continue_overtime',
                'finish_overtime', 'reset', 'goto',
                'start_phase', 'pause_phase', 'resume_phase', 'end_phase',
            ])],
            'speaker_id' => ['nullable', 'integer'],
            'phase' => ['nullable', Rule::in(['rebuttal', 'qa'])],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
