<?php

namespace App\Enums;

enum ChallengeStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Judging = 'judging';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
