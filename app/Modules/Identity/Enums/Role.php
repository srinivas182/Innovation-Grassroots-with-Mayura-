<?php

namespace App\Modules\Identity\Enums;

/**
 * Every role a person can hold. One account can hold several roles.
 */
enum Role: string
{
    case Student = 'student';
    case Founder = 'founder';
    case Mentor = 'mentor';
    case Investor = 'investor';
    case IdeaBuyer = 'idea_buyer';
    case OrganisationAdmin = 'organisation_admin';
    case CorporateAdmin = 'corporate_admin';
    case ServiceProvider = 'service_provider';
    case Moderator = 'moderator';
    case Admin = 'admin';
    case Guardian = 'guardian';
    case CampusAmbassador = 'campus_ambassador';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student / Learner',
            self::Founder => 'Innovator / Founder',
            self::Mentor => 'Mentor',
            self::Investor => 'Investor',
            self::IdeaBuyer => 'Idea Buyer / Development Partner',
            self::OrganisationAdmin => 'Support Organisation',
            self::CorporateAdmin => 'Corporate / Municipality',
            self::ServiceProvider => 'Service Provider',
            self::Moderator => 'Platform Moderator',
            self::Admin => 'Platform Administrator',
            self::Guardian => 'Parent / Guardian',
            self::CampusAmbassador => 'Campus Ambassador',
        };
    }

    /** Roles a person may choose at sign-up (staff roles are assigned by an administrator). */
    public function isSelfService(): bool
    {
        // S27 Campus ambassadors sign up themselves, choosing their campus (one a campus).
        return ! in_array($this, [self::Moderator, self::Admin, self::Guardian], true);
    }

    /** Supporting roles do not have a full dashboard of their own. */
    public function isSupporting(): bool
    {
        return in_array($this, [self::Guardian, self::CampusAmbassador], true);
    }
}
