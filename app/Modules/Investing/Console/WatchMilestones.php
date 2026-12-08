<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestoneReviews;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Console\Command;

/**
 * S15.2 Daily: alert our team about milestone decisions past their five working days (nothing is
 * ever released by silence), and tell founders, investors and the mentor once when a late monthly
 * update puts the next milestone at risk.
 */
class WatchMilestones extends Command
{
    protected $signature = 'milestones:watch';

    protected $description = 'Alert staff about overdue milestone decisions and flag milestones at risk from late updates';

    public function handle(Notifier $notifier): int
    {
        $overdue = 0;
        foreach (Milestone::with('plan.venture')->whereIn('status', Milestone::UNDER_REVIEW)->whereNull('overdue_alerted_at')->get() as $m) {
            if (now()->lte(MilestoneReviews::decideBy($m))) {
                continue;
            }
            $m->update(['overdue_alerted_at' => now()]);
            foreach (MilestoneReviews::staff($m->status === 'appealed' ? $m->decided_by : null) as $person) {
                $notifier->send($person, Category::Funding, 'Overdue: milestone '.$m->position.' of '.$m->plan->venture->name,
                    'The decision was due on '.MilestoneReviews::decideBy($m)->toFormattedDateString().'. The money stays in escrow until someone decides.', '/milestones/'.$m->id, 'Decide now', urgent: true);
            }
            $overdue++;
        }

        $atRisk = 0;
        $pending = Milestone::with('plan.venture', 'plan.milestones')->where('status', 'pending')->where('position', '>', 1)->whereNull('at_risk_alerted_at')
            ->whereHas('plan', fn ($q) => $q->where('status', 'published'))->get();
        foreach ($pending->groupBy('milestone_plan_id') as $milestones) {
            $next = $milestones->sortBy('position')->first();
            if ($next === null || ! MilestoneReviews::atRisk($next)) {
                continue;
            }
            $next->update(['at_risk_alerted_at' => now()]);
            $venture = $next->plan->venture;
            $people = ReviewNotifications::founders($venture)->merge(Updates::watchers($venture))->unique('id');
            foreach ($people as $person) {
                $notifier->send($person, Category::Funding, 'Milestone '.$next->position.' of '.$venture->name.' is at risk',
                    'The monthly update is late. Milestones are judged partly on the updates, so the founders should send it now.', '/ventures/'.$venture->slug.'/updates', 'Open updates');
            }
            $atRisk++;
        }
        $this->info("{$overdue} overdue decisions, {$atRisk} milestones at risk.");

        return self::SUCCESS;
    }
}
