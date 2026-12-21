<?php

namespace App\Policies;

use App\Enums\InterestStatus;
use App\Models\Conversation;
use App\Models\Interest;
use App\Models\User;
use App\Models\UserBlock;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if (! $conversation->containsParticipant($user)) {
            return false;
        }

        $participants = User::query()
            ->whereKey([$conversation->participant_low_user_id, $conversation->participant_high_user_id])
            ->whereNull('deletion_started_at')
            ->get();

        if ($participants->count() !== 2) {
            return false;
        }

        return ! $participants->firstWhere('id', $user->getKey())->isSuspended();
    }

    public function startFromInterest(User $user, Interest $interest): bool
    {
        if ($interest->status !== InterestStatus::Accepted
            || ! in_array($user->getKey(), [
                $interest->sender_user_id,
                $interest->recipient_user_id,
            ], true)
            || $user->isSuspended()
            || $user->isDeletionPending()
            || $interest->sender?->isSuspended()
            || $interest->recipient?->isSuspended()
            || $interest->sender?->isDeletionPending()
            || $interest->recipient?->isDeletionPending()) {
            return false;
        }

        [$lowUserId, $highUserId] = $this->orderedPair(
            $interest->sender_user_id,
            $interest->recipient_user_id,
        );

        $existing = Conversation::query()
            ->where('participant_low_user_id', $lowUserId)
            ->where('participant_high_user_id', $highUserId)
            ->exists();

        return $existing
            || ! UserBlock::blocksEitherWay($lowUserId, $highUserId);
    }

    public function send(User $user, Conversation $conversation): bool
    {
        if (! $conversation->containsParticipant($user)) {
            return false;
        }

        $other = $conversation->otherParticipant($user);

        if ($other === null) {
            return false;
        }

        $participantIds = [$user->getKey(), $other->getKey()];
        $activeParticipantCount = User::query()
            ->whereKey($participantIds)
            ->notSuspended()
            ->count();

        return $activeParticipantCount === 2
            && ! UserBlock::blocksEitherWay($user->getKey(), $other->getKey());
    }

    public function archive(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    public function updateReadCursor(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    /**
     * @return array{int, int}
     */
    private function orderedPair(int $firstUserId, int $secondUserId): array
    {
        return $firstUserId < $secondUserId
            ? [$firstUserId, $secondUserId]
            : [$secondUserId, $firstUserId];
    }
}
