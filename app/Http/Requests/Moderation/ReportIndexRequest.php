<?php

namespace App\Http\Requests\Moderation;

use App\Enums\MessageReportStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('moderator') === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', Rule::enum(MessageReportStatus::class)],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return (int) $this->validated('per_page', 15);
    }

    public function statusFilter(): ?MessageReportStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? MessageReportStatus::from($status) : null;
    }
}
