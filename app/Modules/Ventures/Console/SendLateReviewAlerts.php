<?php

namespace App\Modules\Ventures\Console;

use App\Models\User;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\VentureReview;
use Illuminate\Console\Command;

/** Daily: tell staff about due-diligence reviews past their 7-day target (once per review). */
class SendLateReviewAlerts extends Command
{
    protected $signature = 'reviews:late-alerts';

    protected $description = 'Alert staff about late due-diligence reviews';

    public function handle(Notifier $notifier): int
    {
        $late = VentureReview::with('venture:id,name')->whereIn('status', VentureReview::ACTIVE)->where('due_at', '<', now())->whereNull('late_alerted_at')->get();
        $staff = User::role(['moderator', 'admin'])->get();
        foreach ($late as $review) {
            $people = $review->assigned_to !== null ? $staff->where('id', $review->assigned_to) : $staff;
            foreach ($people as $member) {
                $notifier->send($member, Category::Ventures, 'Late review: '.$review->venture->name, 'Submitted '.$review->submitted_at->diffForHumans().'. Target is '.config('ventures.review.target_days').' days.', '/admin/reviews/'.$review->id, 'Open', urgent: true);
            }
            $review->update(['late_alerted_at' => now()]);
        }
        $this->info("Alerted on {$late->count()} late reviews.");

        return self::SUCCESS;
    }
}
