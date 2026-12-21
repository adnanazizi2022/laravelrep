<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SuspendUserRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:2000'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'actor_admin_id' => ['missing'],
            'target_user_id' => ['missing'],
            'user_id' => ['missing'],
            'role' => ['missing'],
            'suspended_by' => ['missing'],
            'suspended_at' => ['missing'],
            'suspension_expires_at' => ['missing'],
            'suspension_reason' => ['missing'],
            'old_values' => ['missing'],
            'new_values' => ['missing'],
        ];
    }
}
