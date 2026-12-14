<?php

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $serviceName = $this->input('service_name');

        if (is_string($serviceName)) {
            $this->merge(['service_name' => trim($serviceName)]);
        }

        $this->merge(['is_combo' => $this->boolean('is_combo')]);
    }

    public function rules(): array
    {
        return [
            'service_name' => ['required', 'string', 'max:100'],
            'is_combo' => ['required', 'boolean'],
            'duration' => ['required', 'integer', 'min:1'],
            'happy_hour_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99', 'required_without:regular_price'],
            'regular_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99', 'required_without:happy_hour_price'],
        ];
    }
}
