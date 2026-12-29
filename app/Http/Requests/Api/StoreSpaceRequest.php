<?php

namespace App\Http\Requests\Api;

use App\Enums\SpaceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSpaceRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', Rule::enum(SpaceType::class)],
            'target_amount' => ['nullable', 'numeric', 'min:0'],
            'storage_account_id' => [
                Rule::requiredIf(fn () => $this->input('type') === SpaceType::Shared->value),
                'nullable',
                'integer',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $accountId = $this->input('storage_account_id');
            $userId = $this->user()?->getKey();

            if (! $userId || blank($accountId)) {
                return;
            }

            $ownsAccount = $this->user()
                ->storageAccounts()
                ->whereKey($accountId)
                ->exists();

            if (! $ownsAccount) {
                $validator->errors()->add('storage_account_id', 'The selected storage account is invalid.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'storage_account_id.required' => 'Select where this shared space is stored.',
        ];
    }
}
