<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;

class MessageReportPolicy
{
    public function create(User $user, MessageReport $report): bool
    {
        $conversation = Conversation::query()->find($report->conversation_id);

        if ($conversation === null || ! $conversation->containsParticipant($user)) {
            return false;
        }

        $other = $conversation->otherParticipant($user);

        if ($other === null || $other->getKey() !== $report->reported_user_id) {
            return false;
        }

        if ($report->message_id === null) {
            return true;
        }

        return Message::query()
            ->whereKey($report->message_id)
            ->where('conversation_id', $conversation->getKey())
            ->where('sender_user_id', $other->getKey())
            ->exists();
    }

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Moderator;
    }

    public function view(User $user, MessageReport $report): bool
    {
        return $user->role === UserRole::Moderator;
    }

    public function update(User $user, MessageReport $report): bool
    {
        return $user->role === UserRole::Moderator;
    }

    public function delete(User $user, MessageReport $report): bool
    {
        return false;
    }
}
