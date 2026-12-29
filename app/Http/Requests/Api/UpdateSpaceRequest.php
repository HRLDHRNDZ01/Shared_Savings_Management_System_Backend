<?php

namespace App\Http\Requests\Api;

use App\Enums\SpaceType;
use App\Models\Space;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSpaceRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'target_amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'storage_account_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $accountId = $this->input('storage_account_id');
            $userId = $this->user()?->getKey();
            $space = $this->route('space');

            if ($this->exists('storage_account_id') && $space instanceof Space && $space->type === SpaceType::Shared && blank($accountId)) {
                $validator->errors()->add('storage_account_id', 'Select where this shared space is stored.');
            }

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
            'target_amount.required' => 'Enter a valid goal amount.',
            'target_amount.min' => 'Enter a valid goal amount.',
            'storage_account_id.required' => 'Select where this shared space is stored.',
        ];
    }
}
