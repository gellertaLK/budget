<?php

namespace App\Http\Requests;

use App\Http\Controllers\BankConnectionController;
use App\Models\Account;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AccountUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->route('account');
        $user = $this->user();

        if (! $user || ! $account instanceof Account || ! $user->can('update', $account)) {
            return false;
        }

        // Hiding is an admin-only privilege on his own accounts. Even sending
        // is_hidden=false is refused for a member.
        return ! $this->has('is_hidden') || $user->is_admin;
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.BankConnectionController::ACCOUNT_NAME_MAX],
            'is_tracked' => ['required', 'boolean'],
            'is_hidden' => ['sometimes', 'boolean'],
        ];
    }
}
