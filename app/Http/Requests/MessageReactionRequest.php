<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Foundation\Http\FormRequest;

abstract class MessageReactionRequest extends FormRequest
{
    protected function authorizesConversationMessage(): bool
    {
        $conversation = $this->route('conversation');
        $message = $this->route('message');

        return $conversation instanceof Conversation
            && $message instanceof Message
            && $message->conversation_id === $conversation->getKey()
            && $this->user()?->can('view', $conversation) === true;
    }
}
