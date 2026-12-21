<?php

namespace App\Http\Requests;

use App\Enums\IdentityVerificationOutcome;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideIdentityVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->value === 'admin';
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(IdentityVerificationOutcome::class)],
            'reason' => [
                Rule::requiredIf($this->input('decision') === IdentityVerificationOutcome::Rejected->value),
                'nullable',
                'string',
                'max:2000',
            ],
            'verification_request_id' => ['prohibited'],
            'admin_user_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'ai' => ['prohibited'],
            'ai_analysis' => ['prohibited'],
            'ai_decision' => ['prohibited'],
            'ai_result' => ['prohibited'],
            'approved_by_ai' => ['prohibited'],
            'rejected_by_ai' => ['prohibited'],
            'analysis' => ['prohibited'],
        ];
    }
}
