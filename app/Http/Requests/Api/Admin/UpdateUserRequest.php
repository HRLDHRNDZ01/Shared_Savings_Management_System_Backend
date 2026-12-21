<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('username')) {
            $this->merge([
                'username' => Str::lower(trim((string) $this->input('username'))),
            ]);
        }

        if ($this->has('email')) {
            $this->merge([
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');
        $userId = $user instanceof User ? $user->getKey() : $user;

        return [
            'username' => [
                'sometimes',
                'required',
                'string',
                'alpha_dash',
                'min:3',
                'max:50',
                Rule::unique('tbl_users', 'username')->ignore($userId, 'user_id'),
            ],
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('tbl_users', 'email')->ignore($userId, 'user_id'),
            ],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'role' => ['sometimes', 'required', Rule::enum(Role::class)],
            'user_group_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:tbl_user_groups,user_group_id',
                Rule::prohibitedIf(fn () => $this->input('role') === Role::Admin->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.required' => 'Username is required.',
            'username.alpha_dash' => 'Username may only contain letters, numbers, dashes, and underscores.',
            'username.min' => 'Username must be at least 3 characters.',
            'username.unique' => 'This username is already taken.',
            'first_name.required' => 'First name is required.',
            'last_name.required' => 'Last name is required.',
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email is already registered.',
            'password.confirmed' => 'Password confirmation does not match.',
            'role.enum' => 'Role must be either admin or user.',
            'user_group_id.exists' => 'The selected user group is invalid.',
            'user_group_id.prohibited' => 'Admin users cannot be assigned to a user group.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'first name',
            'last_name' => 'last name',
            'contact_number' => 'contact number',
            'user_group_id' => 'user group',
            'password_confirmation' => 'password confirmation',
        ];
    }
}
