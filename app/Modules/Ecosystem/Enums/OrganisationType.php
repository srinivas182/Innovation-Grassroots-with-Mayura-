<?php

namespace App\Modules\Ecosystem\Enums;

enum OrganisationType: string
{
    case Incubator = 'incubator';
    case University = 'university';
    case TvetCollege = 'tvet_college';
    case Seta = 'seta';
    case EsdProgramme = 'esd_programme';
    case Corporate = 'corporate';
    case Municipality = 'municipality';
    case CommunityHub = 'community_hub';
    case ServiceProvider = 'service_provider';
}
