<?php

namespace App\Modules\Platform\Billing;

use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Billing\Models\Plan;

/** Prices for public pages, in rand. Plans in the back office are the single source. */
final class Pricing
{
    /** @return array{investor_monthly: int, investor_yearly: int, organisation_yearly: int, organisation_growth_yearly: int, corporate_yearly: int, note: string|null} */
    public static function all(): array
    {
        return [
            'investor_monthly' => Plan::rands('investor_monthly'),
            'investor_yearly' => Plan::rands('investor_yearly'),
            'organisation_yearly' => Plan::rands('organisation_starter'),
            'organisation_growth_yearly' => Plan::rands('organisation_growth'),
            'corporate_yearly' => Plan::rands('corporate_challenges'),
            'note' => SiteSettings::get('pricing')['note'] ?? null,
        ];
    }
}
