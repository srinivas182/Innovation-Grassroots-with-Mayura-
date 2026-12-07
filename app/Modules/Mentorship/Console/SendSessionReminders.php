<?php

namespace App\Modules\Mentorship\Console;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** Every five minutes: WhatsApp reminders 24 hours and 1 hour before each session, sent once each. */
class SendSessionReminders extends Command
{
    protected $signature = 'mentorship:session-reminders';

    protected $description = 'Send WhatsApp reminders 24 hours and 1 hour before mentoring sessions';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        $upcoming = Meeting::with(['team.members', 'mentorship.mentor'])->where('status', 'scheduled')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->get();

        foreach ($upcoming as $meeting) {
            $hourAway = $meeting->starts_at->lte(now()->addHour());
            // The day-before reminder only makes sense if the session was booked at least a day ahead.
            $dayAway = ! $hourAway && $meeting->created_at->lte($meeting->starts_at->copy()->subDay());

            if ($hourAway && $meeting->reminded_hour_at === null) {
                $this->remind($notifier, $meeting, 'in 1 hour');
                $meeting->update(['reminded_hour_at' => now(), 'reminded_day_at' => $meeting->reminded_day_at ?? now()]);
                $sent++;
            } elseif ($dayAway && $meeting->reminded_day_at === null) {
                $this->remind($notifier, $meeting, 'tomorrow');
                $meeting->update(['reminded_day_at' => now()]);
                $sent++;
            }
        }
        $this->info("Sent reminders for {$sent} sessions.");

        return self::SUCCESS;
    }

    private function remind(Notifier $notifier, Meeting $meeting, string $when): void
    {
        $time = $meeting->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i');
        /** @var Collection<int, User> $people */
        $people = $meeting->team->members->push($meeting->mentorship->mentor);
        foreach ($people->unique('id') as $person) {
            $notifier->send($person, Category::Mentoring, 'Mentoring session '.$when.': '.$meeting->team->name, $time.' SAST. Join: '.$meeting->join_url,
                '/teams/'.$meeting->team->slug.'/workspace/meetings', 'Open', urgent: true);
        }
    }
}
