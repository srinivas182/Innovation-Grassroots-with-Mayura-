<?php

namespace App\Modules\Platform\Billing;

use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Ventures\Support\ListingFee;

/** What a paid plan switches on, and off again when it ends. */
class Entitlements
{
    public function grant(Subscription $subscription): void
    {
        $plan = $subscription->plan;
        $user = $subscription->user;

        match ($plan->audience) {
            'investor' => InvestorProfile::firstOrCreate(['user_id' => $user->id])->update([
                'plan' => 'member', 'plan_period' => $plan->interval === 'year' ? 'yearly' : 'monthly', 'payment_status' => 'paid',
            ]),
            'organisation' => $subscription->organisation?->update(['licence' => $plan->licence ?? 'starter', 'licence_status' => 'active']),
            'corporate' => $subscription->organisation?->update(['licence_status' => 'active']),
            'idea_buyer' => $user->hasRole('idea_buyer') ? null : $user->assignRole('idea_buyer'),
            'provider' => $user->hasRole('service_provider') ? null : $user->assignRole('service_provider'),
            // S6-C2: a paid listing package lists the checked venture.
            'venture_listing' => $subscription->venture !== null ? ListingFee::paid($subscription->venture) : null,
            default => null,
        };
    }

    public function revoke(Subscription $subscription): void
    {
        $plan = $subscription->plan;
        $user = $subscription->user;
        $stillActive = Subscription::where('user_id', $user->id)->where('id', '!=', $subscription->id)->where('status', 'active')
            ->whereHas('plan', fn ($q) => $q->where('audience', $plan->audience))->exists();
        if ($stillActive) {
            return;
        }

        match ($plan->audience) {
            'investor' => InvestorProfile::where('user_id', $user->id)->update(['plan' => 'free', 'payment_status' => 'expired']),
            'organisation', 'corporate' => $subscription->organisation?->update(['licence_status' => 'expired']),
            'idea_buyer' => $user->removeRole('idea_buyer'),
            'provider' => $user->removeRole('service_provider'),
            default => null,
        };
    }
}
