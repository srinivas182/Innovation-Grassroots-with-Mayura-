<?php

namespace App\Modules\Investing\Console;

use App\Models\User;
use App\Modules\Investing\Statements\InvestorStatement;
use App\Modules\Investing\Statements\TaxYear;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S13.2 On 1 March: tells every investor with activity in the tax year just ended that their statement is ready. */
class SendAnnualStatements extends Command
{
    protected $signature = 'statements:annual';

    protected $description = 'Tell investors their statement for the tax year just ended is ready';

    public function handle(Notifier $notifier): int
    {
        $year = TaxYear::containing(now()->subMonth())->year;
        $sent = 0;
        foreach (User::role('investor')->get() as $investor) {
            if (in_array($year, InvestorStatement::years($investor), true)) {
                $notifier->send($investor, Category::Funding, 'Your investment statement for tax year '.$year.' is ready', 'It lists your commitments, escrow payments and the base cost of your holdings for capital gains tax.', '/investor/statements', 'Download');
                $sent++;
            }
        }
        $this->info("Told {$sent} investors.");

        return self::SUCCESS;
    }
}
