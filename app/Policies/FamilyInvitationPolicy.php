<?php

namespace App\Policies;

use App\Enums\FamilyInvitationStatus;
use App\Models\FamilyInvitation;
use App\Models\User;

class FamilyInvitationPolicy
{
    public function view(User $user, FamilyInvitation $invitation): bool
    {
        return $user->getKey() === $invitation->owner_user_id
            || $user->getKey() === $invitation->invited_user_id
            || (
                $invitation->status === FamilyInvitationStatus::Pending
                && $invitation->invited_user_id === null
                && is_string($invitation->invited_email)
                && hash_equals(
                    mb_strtolower($invitation->invited_email),
                    mb_strtolower($user->email),
                )
            );
    }

    public function respond(User $user, FamilyInvitation $invitation): bool
    {
        if (! $user->hasVerifiedEmail()
            || $user->getKey() === $invitation->owner_user_id) {
            return false;
        }

        return $user->getKey() === $invitation->invited_user_id
            || (
                $invitation->status === FamilyInvitationStatus::Pending
                && $invitation->invited_user_id === null
                && is_string($invitation->invited_email)
                && hash_equals(
                    mb_strtolower($invitation->invited_email),
                    mb_strtolower($user->email),
                )
            );
    }

    public function revoke(User $user, FamilyInvitation $invitation): bool
    {
        return $user->getKey() === $invitation->owner_user_id
            && in_array(
                $invitation->status,
                [FamilyInvitationStatus::Pending, FamilyInvitationStatus::Accepted],
                true,
            );
    }

    public function leave(User $user, FamilyInvitation $invitation): bool
    {
        return $user->getKey() === $invitation->invited_user_id
            && $invitation->status === FamilyInvitationStatus::Accepted;
    }

    public function viewProfile(User $user, FamilyInvitation $invitation): bool
    {
        return $user->getKey() === $invitation->invited_user_id
            && ! $user->isDeletionPending()
            && ! $invitation->owner()->first()?->isDeletionPending()
            && $invitation->status === FamilyInvitationStatus::Accepted
            && in_array('view_limited_profile', $invitation->permissions, true);
    }
}
