<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
            'reason' => ['required', 'string', 'not_regex:/^\s*$/', 'max:2000'],
            'actor_admin_id' => ['missing'],
            'target_user_id' => ['missing'],
            'user_id' => ['missing'],
            'password' => ['missing'],
            'email_verified_at' => ['missing'],
            'remember_token' => ['missing'],
            'two_factor_secret' => ['missing'],
            'two_factor_recovery_codes' => ['missing'],
        ];
    }
}
