<?php

namespace App\Services;

use App\Enums\InterestStatus;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Interest;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StartConversationFromInterest
{
    public function execute(User $user, Interest $interest): Conversation
    {
        return DB::transaction(function () use ($user, $interest): Conversation {
            $lockedInterest = Interest::query()
                ->whereKey($interest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInterest->status !== InterestStatus::Accepted
                || ! in_array($user->getKey(), [
                    $lockedInterest->sender_user_id,
                    $lockedInterest->recipient_user_id,
                ], true)) {
                throw new AuthorizationException;
            }

            $senderId = $lockedInterest->sender_user_id;
            $recipientId = $lockedInterest->recipient_user_id;

            if ($senderId < 1 || $recipientId < 1 || $senderId === $recipientId) {
                throw new AuthorizationException;
            }

            $lowUserId = min($senderId, $recipientId);
            $highUserId = max($senderId, $recipientId);

            $participants = User::query()
                ->whereKey([$lowUserId, $highUserId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $conversation = Conversation::query()
                ->where('participant_low_user_id', $lowUserId)
                ->where('participant_high_user_id', $highUserId)
                ->lockForUpdate()
                ->first();

            if ($conversation !== null) {
                Gate::forUser($user)->authorize('view', $conversation);

                return $conversation;
            }

            if ($participants->count() !== 2
                || $participants->contains(
                    fn (User $participant): bool => $participant->isSuspended() || $participant->isDeletionPending(),
                )) {
                throw new AuthorizationException;
            }

            Gate::forUser($user)->authorize(
                'startFromInterest',
                [Conversation::class, $lockedInterest],
            );

            if (UserBlock::blocksEitherWay($lowUserId, $highUserId)) {
                throw new AuthorizationException;
            }

            $conversation = new Conversation;
            $conversation->participant_low_user_id = $lowUserId;
            $conversation->participant_high_user_id = $highUserId;
            $conversation->save();

            foreach ([$lowUserId, $highUserId] as $participantId) {
                $participant = new ConversationParticipant;
                $participant->conversation_id = $conversation->getKey();
                $participant->user_id = $participantId;
                $participant->save();
            }

            return $conversation;
        }, attempts: 3);
    }
}
