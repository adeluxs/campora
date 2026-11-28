<?php

namespace App\Enums;

enum Visibility: string
{
    case Public = 'public';
    case Followers = 'followers';
    case Private = 'private';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
