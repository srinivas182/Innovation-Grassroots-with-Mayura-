<?php

namespace App\Modules\Identity\Enums;

enum VerificationStatus: string
{
    case Submitted = 'submitted';
    case MoreInfo = 'more_info';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Waiting for review',
            self::MoreInfo => 'More information needed',
            self::Approved => 'Verified',
            self::Rejected => 'Not approved',
        };
    }
}
