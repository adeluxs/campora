<?php

namespace App\Enums;

enum VerificationMethod: string
{
    case InstitutionalEmail = 'institutional_email';
    case IdCard = 'id_card';
    case Institutional = 'institutional';
    case Manual = 'manual';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
