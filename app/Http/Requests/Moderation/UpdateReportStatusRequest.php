<?php

namespace App\Http\Requests\Moderation;

use App\Enums\MessageReportStatus;
use App\Models\MessageReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReportStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('messageReport');

        return $report instanceof MessageReport
            && $this->user()?->can('update', $report) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(MessageReportStatus::class)],
            'moderator_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'id' => ['prohibited'],
            'report_id' => ['prohibited'],
            'message_report_id' => ['prohibited'],
            'moderator_id' => ['prohibited'],
            'moderator_user_id' => ['prohibited'],
            'reporter_user_id' => ['prohibited'],
            'reported_user_id' => ['prohibited'],
            'conversation_id' => ['prohibited'],
            'message_id' => ['prohibited'],
            'previous_status' => ['prohibited'],
            'new_status' => ['prohibited'],
        ];
    }
}
