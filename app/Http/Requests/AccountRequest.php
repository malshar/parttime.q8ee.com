<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        $account = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($account?->id)],
            // The role is chosen once, at creation: an instructor file cannot become an administrator.
            'role' => [$account ? 'prohibited' : 'required', Rule::in([User::ROLE_ADMIN, User::ROLE_INSTRUCTOR])],
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('app.accounts.name'), 'email' => __('app.accounts.email'), 'role' => __('app.accounts.role')];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->email))]);
    }
}
