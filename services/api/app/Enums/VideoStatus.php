<?php

namespace App\Enums;

enum VideoStatus: string
{
    case AwaitingUpload = 'awaiting_upload';
    case Processing = 'processing';
    case Ready = 'ready';
    case Published = 'published';
    case Failed = 'failed';
    case Removed = 'removed';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
