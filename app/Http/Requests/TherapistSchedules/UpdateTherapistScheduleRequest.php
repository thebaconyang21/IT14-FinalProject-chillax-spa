<?php

namespace App\Http\Requests\TherapistSchedules;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTherapistScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'therapist_id' => ['required', 'integer', 'exists:therapists,id'],
            'schedule_date' => ['required', 'date', 'after_or_equal:today'],
            'shift_type' => ['nullable', 'string', 'in:afternoon,evening'],
            'start_time' => ['required_without:shift_type', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_without:shift_type', 'nullable', 'date_format:H:i', 'after:start_time'],
            'publish' => ['sometimes', 'boolean'],
        ];
    }
}
