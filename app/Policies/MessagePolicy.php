<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    public function view(User $user, Message $message): bool
    {
        return $message->conversation !== null
            && $message->conversation->containsParticipant($user);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return (new ConversationPolicy)->send($user, $conversation);
    }
}
