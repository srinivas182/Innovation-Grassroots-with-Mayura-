<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Support\Fx;
use Illuminate\Console\Command;

/** S9-C2 Daily exchange rates for the diaspora currencies. */
class RefreshExchangeRates extends Command
{
    protected $signature = 'rates:refresh';

    protected $description = 'Fetch today\'s exchange rates for USD, GBP, EUR and AUD (manual overrides are kept)';

    public function handle(): int
    {
        $saved = Fx::refresh();
        $this->info("{$saved} rates saved.");

        return self::SUCCESS;
    }
}
