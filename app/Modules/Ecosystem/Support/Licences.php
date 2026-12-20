<?php

namespace App\Modules\Ecosystem\Support;

use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Platform\Billing\Pricing;

/** Organisation licence levels. Prices come from Site settings so administrators can change them. */
final class Licences
{
    /** @return array<string, array{label: string, price: int|null, programmes: int|null, participants: int|null, plan: string|null, features: list<string>}> */
    public static function all(): array
    {
        $pricing = Pricing::all();

        return [
            'starter' => ['label' => 'Starter', 'price' => (int) $pricing['organisation_yearly'], 'programmes' => 1, 'participants' => 50, 'plan' => 'organisation_starter', 'features' => ['Branded page', '1 programme', '50 participants', 'Cohort goals and impact report']],
            'growth' => ['label' => 'Growth', 'price' => (int) $pricing['organisation_growth_yearly'], 'programmes' => 5, 'participants' => 500, 'plan' => 'organisation_growth', 'features' => ['Everything in Starter', '5 programmes', '500 participants', 'SETA, ESD and B-BBEE exports']],
            // QA E2E-07 Corporates and municipalities pay the Corporate challenge licence set in Staff › Billing.
            'corporate' => ['label' => 'Corporate challenge', 'price' => (int) $pricing['corporate_yearly'], 'programmes' => 1, 'participants' => 50, 'plan' => 'corporate_challenges', 'features' => ['Unlimited challenges', 'Judging panels', 'Pilots and supplier search', 'ESD and B-BBEE reports']],
            'enterprise' => ['label' => 'Enterprise', 'price' => null, 'programmes' => null, 'participants' => null, 'plan' => null, 'features' => ['Everything in Growth', 'Unlimited programmes and participants', 'Dedicated support', 'Custom reports']],
        ];
    }

    /** @return array{label: string, price: int|null, programmes: int|null, participants: int|null, plan: string|null, features: list<string>} */
    public static function get(string $licence): array
    {
        return self::all()[$licence] ?? self::all()['starter'];
    }

    /** The licence an organisation of this type starts on (QA E2E-07). */
    public static function defaultFor(?OrganisationType $type): string
    {
        return in_array($type, [OrganisationType::Corporate, OrganisationType::Municipality], true) ? 'corporate' : 'starter';
    }
}
