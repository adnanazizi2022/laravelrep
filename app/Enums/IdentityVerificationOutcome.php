<?php

namespace App\Enums;

enum IdentityVerificationOutcome: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
}
