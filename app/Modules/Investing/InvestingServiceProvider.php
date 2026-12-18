<?php

namespace App\Modules\Investing;

use App\Modules\Investing\Console\CloseClubVotes;
use App\Modules\Investing\Console\ReconcileEscrow;
use App\Modules\Investing\Console\RefreshExchangeRates;
use App\Modules\Investing\Console\SendAnnualStatements;
use App\Modules\Investing\Console\SendFicaReminders;
use App\Modules\Investing\Console\SendPartnerContractReminders;
use App\Modules\Investing\Console\SendUpdateReminders;
use App\Modules\Investing\Console\WatchMilestones;
use App\Modules\Investing\Listeners\UpdateCommitmentOnSigning;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

/**
 * Investing module (Team C): Investors, commitments, deals, portfolio, clubs.
 */
class InvestingServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Investing';
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(LegalDocumentSigned::class, [UpdateCommitmentOnSigning::class, 'handle']);
        if ($this->app->runningInConsole()) {
            $this->commands([SendUpdateReminders::class, CloseClubVotes::class, RefreshExchangeRates::class, SendFicaReminders::class, SendPartnerContractReminders::class, SendAnnualStatements::class, ReconcileEscrow::class, WatchMilestones::class]);
        }
    }
}
