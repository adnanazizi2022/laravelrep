<?php

namespace App\Enums;

enum MessageReportStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [
                self::UnderReview,
                self::Resolved,
                self::Rejected,
            ], true),
            self::UnderReview => in_array($next, [
                self::Resolved,
                self::Rejected,
            ], true),
            self::Resolved, self::Rejected => false,
        };
    }
}
