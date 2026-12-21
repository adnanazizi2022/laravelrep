<?php

namespace App\Policies;

use App\Enums\IdentityVerificationStatus;
use App\Enums\UserRole;
use App\Models\IdentityVerificationRequest;
use App\Models\User;

class IdentityVerificationRequestPolicy
{
    public function view(User $user, IdentityVerificationRequest $verificationRequest): bool
    {
        return $user->role === UserRole::Admin
            || $verificationRequest->user_id === $user->getKey();
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail() && ! $user->isSuspended() && ! $user->isDeletionPending();
    }

    public function viewDocument(User $user, IdentityVerificationRequest $verificationRequest): bool
    {
        return $user->role === UserRole::Admin
            && in_array($verificationRequest->status, [
                IdentityVerificationStatus::Submitted,
                IdentityVerificationStatus::UnderReview,
                IdentityVerificationStatus::Approved,
                IdentityVerificationStatus::Rejected,
            ], true);
    }

    public function decide(User $user, IdentityVerificationRequest $verificationRequest): bool
    {
        return $user->role === UserRole::Admin
            && in_array($verificationRequest->status, [
                IdentityVerificationStatus::Submitted,
                IdentityVerificationStatus::UnderReview,
            ], true);
    }
}
