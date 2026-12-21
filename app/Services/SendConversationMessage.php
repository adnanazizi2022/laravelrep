<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SendConversationMessage
{
    public function execute(User $user, Conversation $conversation, string $body): Message
    {
        return DB::transaction(function () use ($user, $conversation, $body): Message {
            $other = $conversation->otherParticipant($user);

            if ($other === null) {
                Gate::forUser($user)->authorize('send', [Message::class, $conversation]);
                throw new AuthorizationException;
            }

            $userIds = [$user->getKey(), $other->getKey()];
            sort($userIds);
            $lockedParticipants = User::query()
                ->whereKey($userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedParticipants->count() !== 2
                || $lockedParticipants->contains(
                    fn (User $participant): bool => $participant->isSuspended() || $participant->isDeletionPending(),
                )) {
                throw new AuthorizationException;
            }

            Gate::forUser($user)->authorize('send', [Message::class, $conversation]);

            $message = new Message;
            $message->conversation_id = $conversation->getKey();
            $message->sender_user_id = $user->getKey();
            $message->body = $body;
            $message->save();
            $conversation->touch();
            $other->notify(new NewMessageNotification(
                (int) $conversation->getKey(),
                (int) $message->getKey(),
            ));

            return $message;
        }, attempts: 3);
    }
}
