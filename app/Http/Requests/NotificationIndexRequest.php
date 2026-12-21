<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class NotificationIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return (int) $this->validated('per_page', 15);
    }
}
