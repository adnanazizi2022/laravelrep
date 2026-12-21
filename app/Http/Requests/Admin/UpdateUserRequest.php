<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateUserRequest extends FormRequest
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
        $target = $this->route('user');
        $targetId = $target instanceof User ? $target->getKey() : $target;

        return [
            'name' => ['required', 'string', 'not_regex:/^\s*$/', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($targetId),
            ],
            'gender' => ['sometimes', 'nullable', Rule::in(['female', 'male', 'other'])],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'not_regex:/^\s*$/', 'max:2000'],
            'role' => ['missing'],
            'actor_admin_id' => ['missing'],
            'target_user_id' => ['missing'],
            'password' => ['missing'],
            'email_verified_at' => ['missing'],
            'remember_token' => ['missing'],
            'two_factor_secret' => ['missing'],
            'two_factor_recovery_codes' => ['missing'],
        ];
    }

    /**
     * @return array{name: string, email: string, reason: string, gender?: string|null, city?: string|null, country?: string|null}
     */
    public function adminData(): array
    {
        $data = $this->validated();
        $name = $data['name'] ?? null;
        $email = $data['email'] ?? null;
        $reason = $data['reason'] ?? null;

        if (! is_string($name) || ! is_string($email) || ! is_string($reason)) {
            throw ValidationException::withMessages([
                'user' => ['The user details are invalid.'],
            ]);
        }

        $result = [
            'name' => $name,
            'email' => $email,
            'reason' => $reason,
        ];

        foreach (['gender', 'city', 'country'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            if ($value !== null && ! is_string($value)) {
                throw ValidationException::withMessages([
                    $field => ['The profile value is invalid.'],
                ]);
            }

            $result[$field] = $value;
        }

        return $result;
    }
}
