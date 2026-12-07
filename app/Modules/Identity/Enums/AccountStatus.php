<?php

namespace App\Modules\Identity\Enums;

enum AccountStatus: string
{
    case Active = 'active';
    /** Under 18: waiting for a parent or guardian to consent. */
    case PendingGuardian = 'pending_guardian';
    case Suspended = 'suspended';
}
