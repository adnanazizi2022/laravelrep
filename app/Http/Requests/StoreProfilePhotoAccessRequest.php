<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProfilePhotoAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'owner_user_id' => ['prohibited'],
            'requester_user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'responded_at' => ['prohibited'],
            'revoked_at' => ['prohibited'],
        ];
    }
}
