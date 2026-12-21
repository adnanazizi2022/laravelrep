<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMessageReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && $this->user()?->can('view', $conversation) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $conversation = $this->route('conversation');
        $conversationId = $conversation instanceof Conversation
            ? $conversation->getKey()
            : 0;

        return [
            'message_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('messages', 'id')->where('conversation_id', $conversationId),
            ],
            'reason' => ['required', 'string', 'max:100'],
            'details' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'conversation_id' => ['prohibited'],
            'reporter_user_id' => ['prohibited'],
            'reported_user_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
