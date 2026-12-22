<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** Applications without a reply after 7 days lapse, so teams can apply elsewhere. Runs daily. */
class LapseMentorshipRequests extends Command
{
    protected $signature = 'mentorship:lapse-requests';

    protected $description = 'Lapse mentor applications that had no reply within 7 days';

    public function handle(Notifier $notifier): int
    {
        $count = 0;
        MentorshipRequest::with(['team.members', 'mentor'])->whereIn('status', ['open', 'question'])->where('expires_at', '<', now())
            ->chunkById(200, function ($rows) use ($notifier, &$count): void {
                foreach ($rows as $request) {
                    /** @var MentorshipRequest $request */
                    $request->update(['status' => 'lapsed', 'closed_reason' => 'lapsed']);
                    // S29 The place frees up straight away, so a mentor who never replies cannot hold a student back.
                    foreach ($request->team->members as $member) {
                        $notifier->send($member, Category::Applications, $request->mentor->name.' did not reply within '.MentorshipRequest::REPLY_DAYS.' days',
                            'Your application closed, so you can apply to another mentor (up to '.MentorshipRequest::MAX_OPEN.' at a time).', '/mentors/for-you', 'Apply to another mentor', alwaysEmail: true);
                    }
                    $notifier->send($request->mentor, Category::Applications, 'An application from '.$request->team->name.' closed',
                        'You did not reply within '.MentorshipRequest::REPLY_DAYS.' days, so the team can apply elsewhere.', '/mentor/inbox');
                    $count++;
                }
            });
        $this->info("Lapsed {$count} applications.");

        return self::SUCCESS;
    }
}
