<?php

namespace App\Policies;

use App\Enums\InterestStatus;
use App\Models\Interest;
use App\Models\User;

class InterestPolicy
{
    public function view(User $user, Interest $interest): bool
    {
        return $user->getKey() === $interest->sender_user_id
            || $user->getKey() === $interest->recipient_user_id;
    }

    public function send(User $user, User $recipient): bool
    {
        return $user->getKey() !== $recipient->getKey();
    }

    public function accept(User $user, Interest $interest): bool
    {
        return $user->is($interest->recipient)
            && $interest->status === InterestStatus::Pending;
    }

    public function reject(User $user, Interest $interest): bool
    {
        return $user->is($interest->recipient)
            && $interest->status === InterestStatus::Pending;
    }

    public function withdraw(User $user, Interest $interest): bool
    {
        return $user->is($interest->sender)
            && $interest->status === InterestStatus::Pending;
    }
}
