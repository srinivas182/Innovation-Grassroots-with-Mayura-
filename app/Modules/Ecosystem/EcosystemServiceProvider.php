<?php

namespace App\Modules\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Console\BuildAmbassadorPayouts;
use App\Modules\Ecosystem\Console\CheckAmbassadorPayoutPayments;
use App\Modules\Ecosystem\Console\SendCheckins;
use App\Modules\Ecosystem\Console\SendEventReminders;
use App\Modules\Ecosystem\Console\SendFundingDeadlineAlerts;
use App\Modules\Ecosystem\Console\SendOpportunityAlerts;
use App\Modules\Ecosystem\Console\SendPilotReport;
use App\Modules\Ecosystem\Console\SendSupplierExpiryReminders;
use App\Modules\Ecosystem\Rewards\FakePayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutDriver;
use App\Modules\Ecosystem\Support\ImpactMetrics;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Mentorship\Models\JobApplication;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Ecosystem module (Team D): Organisations, cohorts, challenges, pilots, suppliers, funding, services, events, content.
 */
class EcosystemServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ecosystem';
    }

    public function boot(): void
    {
        // S22.4 Airtime and data payouts: the fake driver until the client chooses a provider.
        $this->app->singletonIf(PayoutDriver::class, FakePayoutDriver::class);
        parent::boot();

        // Site-wide business settings (prices) are changed by administrators only.
        Gate::define('admin', fn (User $user): bool => $user->hasRole(Role::Admin->value));

        // S8-A1 Checked results reach the public dashboard at once, not when the cache expires.
        FundingRound::saved(fn (FundingRound $r) => $r->wasChanged('status') || $r->wasRecentlyCreated ? ImpactMetrics::refresh() : null);
        VentureExit::saved(fn (VentureExit $e) => $e->wasChanged('status') ? ImpactMetrics::refresh() : null);
        JobApplication::saved(fn (JobApplication $a) => $a->wasChanged(['hire_confirmed_by_venture_at', 'hire_confirmed_by_person_at']) ? ImpactMetrics::refresh() : null);

        // S8-D1 A referred person verifying their mobile can complete the referrer's reward.
        User::saved(function (User $u): void {
            if ($u->referred_by !== null && $u->wasChanged('mobile_verified_at') && $u->mobile_verified_at !== null && $u->referrer !== null) {
                Referrals::checkReward($u->referrer);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SendFundingDeadlineAlerts::class, SendSupplierExpiryReminders::class, SendOpportunityAlerts::class, SendEventReminders::class, SendCheckins::class, SendPilotReport::class, BuildAmbassadorPayouts::class, CheckAmbassadorPayoutPayments::class]);
        }
    }
}
