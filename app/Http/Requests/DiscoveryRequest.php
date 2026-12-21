<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DiscoveryRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minimumAge = (int) config('profile.minimum_marriage_age');

        return [
            'min_age' => ['nullable', 'integer', 'min:'.$minimumAge, 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:'.$minimumAge, 'max:120'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'education' => ['nullable', 'string', 'max:150'],
            'marital_status' => ['nullable', 'string', 'in:never_married,divorced,widowed'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    $validator->errors()->has('min_age')
                    || $validator->errors()->has('max_age')
                    || ! $this->filled('min_age')
                    || ! $this->filled('max_age')
                ) {
                    return;
                }

                if ((int) $this->input('min_age') > (int) $this->input('max_age')) {
                    $validator->errors()->add(
                        'max_age',
                        __('validation.discovery.age_order'),
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_age.integer' => __('validation.discovery.age_integer'),
            'min_age.min' => __('validation.discovery.minimum_age', [
                'age' => (int) config('profile.minimum_marriage_age'),
            ]),
            'min_age.max' => __('validation.discovery.maximum_age', ['age' => 120]),
            'max_age.integer' => __('validation.discovery.age_integer'),
            'max_age.min' => __('validation.discovery.minimum_age', [
                'age' => (int) config('profile.minimum_marriage_age'),
            ]),
            'max_age.max' => __('validation.discovery.maximum_age', ['age' => 120]),
        ];
    }
}
