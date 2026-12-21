<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateConversationReadCursorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && $this->user()?->can('updateReadCursor', $conversation) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $conversation = $this->route('conversation');

        return [
            'message_id' => [
                'required',
                'integer',
                Rule::exists('messages', 'id')->where(
                    function ($query) use ($conversation): void {
                        $query
                            ->where(
                                'conversation_id',
                                $conversation instanceof Conversation
                                    ? $conversation->getKey()
                                    : 0,
                            )
                            ->where(
                                'sender_user_id',
                                '!=',
                                $this->user()?->getKey() ?? 0,
                            );
                    },
                ),
            ],
            'user_id' => ['prohibited'],
            'conversation_id' => ['prohibited'],
        ];
    }
}
