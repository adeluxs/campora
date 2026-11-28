<?php

namespace App\Enums;

enum ModerationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Flagged = 'flagged';
    case Removed = 'removed';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
