<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case AwaitingEmailCode = 'awaiting_email_code';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case NeedsResubmission = 'needs_resubmission';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
