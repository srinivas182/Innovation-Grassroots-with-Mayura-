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
    case Accelerator = 'accelerator';
    case MakerSpace = 'maker_space';
    case LivingLab = 'living_lab';
    case SciencePark = 'science_park';
    case TechTransfer = 'tech_transfer';
    case GovernmentDepartment = 'government_department';
    case Foundation = 'foundation';

    public function label(): string
    {
        return match ($this) {
            self::Incubator => 'Incubator',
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
            self::Accelerator => 'Accelerator',
            self::MakerSpace => 'Maker space',
            self::LivingLab => 'Living lab',
            self::SciencePark => 'Science or technology park',
            self::TechTransfer => 'Technology transfer office',
            self::GovernmentDepartment => 'Government department or agency',
            self::Foundation => 'Foundation or trust',
        };
    }

    /** Types whose staff can register people in person (S7-B2, S22.1). */
    public function assistsSignUps(): bool
    {
        return in_array($this, [self::CommunityHub, self::MakerSpace, self::LivingLab], true);
    }
}
