<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreFamilyInvitationRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:254'],
            'relationship_type' => ['required', 'string', 'in:parent,sibling,other'],
            'permissions' => ['sometimes', 'array', 'max:1'],
            'permissions.*' => ['string', 'in:view_limited_profile'],
            'status' => ['prohibited'],
            'owner_user_id' => ['prohibited'],
            'invited_user_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'permissions.*.in' => __('validation.family.invalid_permission'),
            'status.prohibited' => __('validation.family.direct_status'),
            'owner_user_id.prohibited' => __('validation.family.direct_owner'),
            'invited_user_id.prohibited' => __('validation.family.direct_invitee'),
        ];
    }
}
