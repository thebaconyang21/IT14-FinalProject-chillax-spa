<?php

namespace App\Http\Requests\Addons;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAddonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $addonName = $this->input('addon_name');

        if (is_string($addonName)) {
            $this->merge(['addon_name' => trim($addonName)]);
        }
    }

    public function rules(): array
    {
        return [
            'addon_name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];
    }
}
