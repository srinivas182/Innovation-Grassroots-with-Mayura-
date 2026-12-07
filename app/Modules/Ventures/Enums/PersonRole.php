<?php

namespace App\Modules\Ventures\Enums;

enum PersonRole: string
{
    case Director = 'director';
    case Shareholder = 'shareholder';
    case DirectorAndShareholder = 'both';
    case TeamMember = 'team_member';
}
