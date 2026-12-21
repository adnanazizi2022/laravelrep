<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateConversationTypingRequest extends FormRequest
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
        return [
            'typing' => ['required', 'boolean'],
            'user_id' => ['prohibited'],
            'conversation_id' => ['prohibited'],
            'body' => ['prohibited'],
            'text' => ['prohibited'],
            'content' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unexpectedKeys = array_diff(array_keys($this->all()), ['typing']);

            if ($unexpectedKeys !== []) {
                $validator->errors()->add(
                    (string) reset($unexpectedKeys),
                    'Unexpected input is not allowed.',
                );
            }
        });
    }
}
