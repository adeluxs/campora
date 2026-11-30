<?php

namespace App\Enums;

enum AccountType: string
{
    case Viewer = 'viewer';
    case Creator = 'creator';
    case Business = 'business';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
