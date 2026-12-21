<?php

namespace App\Http\Requests;

use App\Models\Message;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.Message::MAX_BODY_LENGTH],
            'sender_user_id' => ['prohibited'],
            'sender_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'conversation_id' => ['prohibited'],
            'participant_ids' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
