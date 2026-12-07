<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** Daily: when a goal turns "at risk", the team gets one WhatsApp nudge. */
class NudgeAtRiskGoals extends Command
{
    protected $signature = 'goals:risk-nudges';

    protected $description = 'Nudge teams once when a goal falls behind';

    public function handle(Notifier $notifier): int
    {
        $count = 0;
        TeamGoal::with('team.members')->whereNull('at_risk_notified_at')->whereNotNull('due_on')->where('due_on', '>=', today())
            ->chunkById(200, function ($goals) use ($notifier, &$count): void {
                foreach ($goals as $goal) {
                    /** @var TeamGoal $goal */
                    if ($goal->status() !== 'at_risk') {
                        continue;
                    }
                    foreach ($goal->team->members as $member) {
                        $notifier->send($member, Category::Mentoring, 'Goal at risk: '.$goal->title,
                            $goal->progress().'% done, due '.$goal->due_on?->toFormattedDateString().'. Update progress or ask your mentor for help.',
                            '/teams/'.$goal->team->slug, 'Update', urgent: true);
                    }
                    $goal->update(['at_risk_notified_at' => now()]);
                    $count++;
                }
            });
        $this->info("Nudged {$count} goals.");

        return self::SUCCESS;
    }
}
