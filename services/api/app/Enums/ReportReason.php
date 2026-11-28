<?php

namespace App\Enums;

enum ReportReason: string
{
    case Harassment = 'harassment';
    case Bullying = 'bullying';
    case NonConsensualRecording = 'non_consensual_recording';
    case PrivateInformation = 'private_information';
    case Impersonation = 'impersonation';
    case Copyright = 'copyright';
    case Spam = 'spam';
    case Hate = 'hate';
    case Violence = 'violence';
    case SexualContent = 'sexual_content';
    case Misinformation = 'misinformation';
    case Defamation = 'defamation';
    case SelfHarm = 'self_harm';
    case Other = 'other';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
