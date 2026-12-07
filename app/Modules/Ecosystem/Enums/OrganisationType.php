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
    case School = 'school';
    case Ngo = 'ngo';
    case CampusChapter = 'campus_chapter';

    public function label(): string
    {
        return match ($this) {
            self::Incubator => 'Incubator or accelerator',
            self::University => 'University',
            self::TvetCollege => 'TVET college',
            self::Seta => 'SETA',
            self::EsdProgramme => 'Enterprise and supplier development (ESD)',
            self::Corporate => 'Corporate',
            self::Municipality => 'Municipality',
            self::CommunityHub => 'Community or township hub',
            self::ServiceProvider => 'Service provider',
            self::School => 'School',
            self::Ngo => 'NGO or NPO',
            self::CampusChapter => 'Campus chapter',
        };
    }
}
