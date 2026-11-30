<?php

namespace App\Http\Requests\Customers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'cashier'], true);
    }

    protected function prepareForValidation(): void
    {
        $customerName = $this->input('customer_name');
        $contactNumber = $this->input('contact_number');

        if (is_string($customerName)) {
            $this->merge(['customer_name' => trim($customerName)]);
        }

        if (is_string($contactNumber)) {
            $this->merge(['contact_number' => preg_replace('/[\s()-]/', '', $contactNumber)]);
        }
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:100'],
            'contact_number' => [
                'nullable',
                'string',
                Rule::regex('/^(09|\+639)\d{9}$/'),
                Rule::unique('customers', 'contact_number')
                    ->ignore($this->route('customer'))
                    ->withoutTrashed(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
        ];
    }
}
