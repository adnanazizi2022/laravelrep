<?php

namespace App\Policies;

use App\Enums\PhotoAccessStatus;
use App\Models\ProfilePhoto;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;
use App\Models\UserBlock;

class ProfilePhotoPolicy
{
    public function view(User $viewer, ProfilePhoto $photo): bool
    {
        if (! $viewer->hasVerifiedEmail()) {
            return false;
        }

        $participantIds = array_unique([
            (int) $viewer->getKey(),
            (int) $photo->user_id,
        ]);
        if (User::query()->whereKey($participantIds)->notSuspended()->count() !== count($participantIds)) {
            return false;
        }

        if ($photo->user_id === $viewer->getKey()) {
            return true;
        }

        return ! UserBlock::blocksEitherWay(
            (int) $viewer->getKey(),
            (int) $photo->user_id,
        ) && ProfilePhotoAccessRequest::query()
            ->where('owner_user_id', $photo->user_id)
            ->where('requester_user_id', $viewer->getKey())
            ->where('status', PhotoAccessStatus::Approved->value)
            ->exists();
    }

    public function update(User $user, ProfilePhoto $photo): bool
    {
        return $user->hasVerifiedEmail() && $photo->user_id === $user->getKey();
    }

    public function delete(User $user, ProfilePhoto $photo): bool
    {
        return $user->hasVerifiedEmail() && $photo->user_id === $user->getKey();
    }
}
