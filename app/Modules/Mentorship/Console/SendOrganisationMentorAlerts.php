<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Support\OrganisationMentorStats;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S19.3 Every Monday, organisation admins hear about mentors who are over capacity or have gone quiet. */
class SendOrganisationMentorAlerts extends Command
{
    protected $signature = 'organisations:mentor-alerts';

    protected $description = 'Tell support organisations about mentors over capacity or without a recent session';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        $organisationIds = OrganisationMentor::where('status', OrganisationMentor::ACTIVE)->distinct()->pluck('organisation_id');
        foreach (Organisation::whereIn('id', $organisationIds)->get() as $organisation) {
            $flagged = array_filter(OrganisationMentorStats::rows($organisation), fn (array $r): bool => ($r['alerts'] ?? []) !== []);
            if ($flagged === []) {
                continue;
            }
            $body = implode('; ', array_map(fn (array $r): string => $r['name'].': '.implode(', ', $r['alerts']), $flagged));
            foreach ($organisation->members()->wherePivot('role', 'admin')->get() as $admin) {
                $notifier->send($admin, Category::Mentoring, count($flagged).' of your mentors need attention', $body, '/organisations/'.$organisation->slug.'/mentors', 'See your mentors');
                $sent++;
            }
        }
        $this->info("Sent {$sent} alerts.");

        return self::SUCCESS;
    }
}
