<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class DeleteMessageReactionRequest extends MessageReactionRequest
{
    public function authorize(): bool
    {
        return $this->authorizesConversationMessage();
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unexpectedKeys = array_keys($this->all());

            if ($unexpectedKeys !== []) {
                $validator->errors()->add(
                    (string) reset($unexpectedKeys),
                    'This request does not accept input.',
                );
            }
        });
    }
}
