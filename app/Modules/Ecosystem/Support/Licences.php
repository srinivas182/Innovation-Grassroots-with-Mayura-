<?php

namespace App\Modules\Ecosystem\Support;

use App\Modules\Platform\Billing\Pricing;

/** Organisation licence levels. Prices come from Site settings so administrators can change them. */
final class Licences
{
    /** @return array<string, array{label: string, price: int|null, programmes: int|null, participants: int|null, features: list<string>}> */
    public static function all(): array
    {
        $pricing = Pricing::all();

        return [
            'starter' => ['label' => 'Starter', 'price' => (int) $pricing['organisation_yearly'], 'programmes' => 1, 'participants' => 50, 'features' => ['Branded page', '1 programme', '50 participants', 'Cohort goals and impact report']],
            'growth' => ['label' => 'Growth', 'price' => (int) $pricing['organisation_growth_yearly'], 'programmes' => 5, 'participants' => 500, 'features' => ['Everything in Starter', '5 programmes', '500 participants', 'SETA, ESD and B-BBEE exports']],
            'enterprise' => ['label' => 'Enterprise', 'price' => null, 'programmes' => null, 'participants' => null, 'features' => ['Everything in Growth', 'Unlimited programmes and participants', 'Dedicated support', 'Custom reports']],
        ];
    }

    /** @return array{label: string, price: int|null, programmes: int|null, participants: int|null, features: list<string>} */
    public static function get(string $licence): array
    {
        return self::all()[$licence] ?? self::all()['starter'];
    }
}
