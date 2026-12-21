<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserBlock;

class UserBlockPolicy
{
    public function create(User $user, User $blocked): bool
    {
        return $user->getKey() !== $blocked->getKey();
    }

    public function delete(User $user, UserBlock $block): bool
    {
        return $user->getKey() === $block->blocker_user_id;
    }
}
