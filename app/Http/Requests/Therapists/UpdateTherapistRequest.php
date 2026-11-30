<?php

namespace App\Http\Requests\Therapists;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTherapistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $therapistName = $this->input('therapist_name');
        $contactNumber = $this->input('contact_number');

        if (is_string($therapistName)) {
            $this->merge(['therapist_name' => trim($therapistName)]);
        }

        if (is_string($contactNumber)) {
            $this->merge(['contact_number' => preg_replace('/[\s()-]/', '', $contactNumber)]);
        }
    }

    public function rules(): array
    {
        return [
            'therapist_name' => ['required', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', Rule::regex('/^(09|\+639)\d{9}$/')],
            'availability_status' => ['required', Rule::in(['available', 'in_service', 'off_duty'])],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
        ];
    }
}
