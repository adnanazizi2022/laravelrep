<?php

namespace App\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minimumBirthDate = now()
            ->subYears((int) config('profile.minimum_marriage_age'))
            ->toDateString();

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$minimumBirthDate],
            'country' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'education' => ['nullable', 'string', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'marital_status' => ['required', Rule::in(['never_married', 'divorced', 'widowed'])],
            'bio' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
