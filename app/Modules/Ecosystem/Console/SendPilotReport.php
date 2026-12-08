<?php

namespace App\Modules\Ecosystem\Console;

use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Pilot\PilotHealth;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S11.2 Every Monday: the health of each pilot cohort to staff and the partner organisation's administrators. */
class SendPilotReport extends Command
{
    protected $signature = 'pilot:weekly-report';

    protected $description = 'Send the weekly pilot cohort health report to staff and partner administrators';

    public function handle(Notifier $notifier): int
    {
        $cohorts = Cohort::with('programme.organisation')->where('is_pilot', true)->get();
        foreach ($cohorts as $cohort) {
            $h = PilotHealth::for($cohort);
            $body = "{$h['joined']} of {$h['invited']} joined ({$h['joinedPercent']}%), {$h['active7']} active this week, {$h['goals']} goals set, {$h['sessions7']} sessions this week"
                .($h['nps'] === null ? '' : ", check-in score {$h['nps']}").", {$h['open']} open problems.";
            $recipients = User::role(['admin', 'moderator'])->get()
                ->merge($cohort->programme->organisation->members()->wherePivot('role', 'admin')->get())->unique('id');
            foreach ($recipients as $user) {
                $notifier->send($user, Category::Account, "Pilot this week: {$h['cohort']}", $body, $user->can('staff') ? '/admin/pilot' : '/organisations/'.$cohort->programme->organisation->slug, 'Open the report');
            }
        }
        $this->info("Sent the report for {$cohorts->count()} pilot cohorts.");

        return self::SUCCESS;
    }
}
