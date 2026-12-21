<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\IdentityVerificationDocument;
use App\Models\User;

class IdentityVerificationDocumentPolicy
{
    public function viewMetadata(User $user, IdentityVerificationDocument $document): bool
    {
        return $user->role === UserRole::Admin
            || $document->verificationRequest()->where('user_id', $user->getKey())->exists();
    }

    public function viewContent(User $user, IdentityVerificationDocument $document): bool
    {
        return $user->role === UserRole::Admin
            && $document->verificationRequest()
                ->whereIn('status', ['submitted', 'under_review', 'approved', 'rejected'])
                ->exists();
    }
}
