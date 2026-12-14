<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'username'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => trim($value)]);
            }
        }
    }

    public function rules(): array
    {
        $routeUser = $this->route('user');
        $userId = $routeUser instanceof User ? $routeUser->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => [
                'required',
                'alpha_dash',
                'min:4',
                'max:30',
                Rule::unique('users', 'username')->ignore($this->route('user')),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['admin', 'cashier', 'therapist'])],
            'therapist_id' => [
                'exclude_unless:role,therapist',
                'required',
                'integer',
                Rule::exists('therapists', 'id')->where(function ($query) use ($userId): void {
                    $query->where(function ($query) use ($userId): void {
                        $query->whereNull('user_id')
                            ->where('is_active', true);

                        if ($userId !== null) {
                            $query->orWhere('user_id', $userId);
                        }
                    });
                }),
            ],
        ];
    }
}
