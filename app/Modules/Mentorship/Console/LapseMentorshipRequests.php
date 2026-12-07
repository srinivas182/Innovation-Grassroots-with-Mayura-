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
                    $request->update(['status' => 'lapsed']);
                    foreach ($request->team->members as $member) {
                        $notifier->send($member, Category::Applications, $request->mentor->name.' did not reply in time', 'Your application has lapsed. Apply to another mentor.', '/mentors?team='.$request->team->slug, 'Find a mentor');
                    }
                    $count++;
                }
            });
        $this->info("Lapsed {$count} applications.");

        return self::SUCCESS;
    }
}
