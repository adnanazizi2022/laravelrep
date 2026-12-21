<?php

namespace App\Policies;

use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;

class ProfilePhotoAccessRequestPolicy
{
    public function view(User $user, ProfilePhotoAccessRequest $accessRequest): bool
    {
        return $accessRequest->owner_user_id === $user->getKey()
            || $accessRequest->requester_user_id === $user->getKey();
    }

    public function manage(User $user, ProfilePhotoAccessRequest $accessRequest): bool
    {
        return $accessRequest->owner_user_id === $user->getKey();
    }
}
