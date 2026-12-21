<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'user_group_id' => ['nullable', 'integer', 'exists:tbl_user_groups,user_group_id'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'q.max' => 'Search text must not exceed 100 characters.',
            'role.enum' => 'Role must be either admin or user.',
            'user_group_id.exists' => 'The selected user group is invalid.',
            'per_page.max' => 'You can load at most 100 users per page.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'q' => 'search',
            'user_group_id' => 'user group',
            'per_page' => 'page size',
        ];
    }
}
