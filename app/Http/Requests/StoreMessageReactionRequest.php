<?php

namespace App\Http\Requests;

use App\Models\MessageReaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMessageReactionRequest extends MessageReactionRequest
{
    public function authorize(): bool
    {
        return $this->authorizesConversationMessage();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'emoji' => ['required', 'string', Rule::in(MessageReaction::ALLOWED_EMOJIS)],
            'user_id' => ['prohibited'],
            'sender_user_id' => ['prohibited'],
            'conversation_id' => ['prohibited'],
            'message_id' => ['prohibited'],
            'participant_ids' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unexpectedKeys = array_diff(array_keys($this->all()), ['emoji']);

            if ($unexpectedKeys !== []) {
                $validator->errors()->add(
                    (string) reset($unexpectedKeys),
                    'Unexpected input is not allowed.',
                );
            }
        });
    }
}
