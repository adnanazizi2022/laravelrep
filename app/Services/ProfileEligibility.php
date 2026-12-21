<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

class ProfileEligibility
{
    public function isEligible(User $user): bool
    {
        return ! $user->isSuspended()
            && ! $user->isDeletionPending()
            && $user->hasVerifiedEmail()
            && $user->profile()
                ->whereDate(
                    'date_of_birth',
                    '<=',
                    Carbon::today()
                        ->subYears((int) config('profile.minimum_marriage_age'))
                        ->toDateString(),
                )
                ->exists();
    }
}
