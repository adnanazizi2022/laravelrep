<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProfilePhotoRequest extends FormRequest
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
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.config('profile.photos.max_size_kilobytes'),
                'dimensions:max_width='.config('profile.photos.max_dimension').',max_height='.config('profile.photos.max_dimension'),
            ],
            'user_id' => ['prohibited'],
            'path' => ['prohibited'],
            'mime_type' => ['prohibited'],
            'is_primary' => ['prohibited'],
        ];
    }
}
