<?php

namespace App\Modules\Investing\Console;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S22.3 Tells administrators 30 and 7 days before a partner's contract expires, and on the day it does. Runs daily. */
class SendPartnerContractReminders extends Command
{
    protected $signature = 'partners:contract-reminders';

    protected $description = 'Remind administrators before licensed partners\' contracts expire';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        foreach (InvestmentPartner::whereNotNull('contract_expires_on')->get() as $partner) {
            $days = (int) today()->diffInDays($partner->contract_expires_on, false);
            if (! in_array($days, [30, 7, -1], true)) {
                continue;
            }
            $title = $days < 0 ? 'Contract expired: '.$partner->name : 'Contract with '.$partner->name.' ends in '.$days.' days';
            $body = $days < 0 ? 'New payments through this partner are stopped until the contract is renewed.' : 'Renew it and update the expiry date in Admin → Investment partners.';
            foreach (User::role('admin')->get() as $admin) {
                $notifier->send($admin, Category::Funding, $title, $body, '/admin/partners', 'Open partners', urgent: $days <= 7);
                $sent++;
            }
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
