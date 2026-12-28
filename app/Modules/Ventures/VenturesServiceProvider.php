<?php

namespace App\Modules\Ventures;

use App\Modules\Platform\Billing\Events\InvoicePaid;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Ventures\Console\SendLateReviewAlerts;
use App\Modules\Ventures\Documents\StampWatermarker;
use App\Modules\Ventures\Documents\Watermarker;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

/**
 * Ventures module (Team C): Ventures, companies, people, documents and data rooms.
 */
class VenturesServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ventures';
    }

    public function register(): void
    {
        $this->app->bind(Watermarker::class, StampWatermarker::class);
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(LegalDocumentSigned::class, [IdeaBank::class, 'onSigned']);
        // S55 A paid Idea Bank invoice lists the idea, starts the featured spot or adds unlocks.
        Event::listen(InvoicePaid::class, fn (InvoicePaid $e) => IdeaMarket::invoicePaid($e->invoice));

        if ($this->app->runningInConsole()) {
            $this->commands([SendLateReviewAlerts::class]);
        }
    }
}
