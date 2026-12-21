<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SyncGroupMenusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'menu_ids' => ['present', 'array'],
            'menu_ids.*' => ['integer', 'exists:tbl_sidebar_menus,sidebar_menu_id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'menu_ids.present' => 'Select the sidebar menus before saving.',
            'menu_ids.array' => 'Sidebar menus must be sent as a list.',
            'menu_ids.*.exists' => 'One or more selected sidebar menus are invalid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'menu_ids' => 'sidebar menus',
        ];
    }
}
