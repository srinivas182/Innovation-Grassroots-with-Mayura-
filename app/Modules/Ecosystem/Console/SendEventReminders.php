<?php

namespace App\Modules\Ecosystem\Console;

use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S6-D2 Reminders a day and an hour before an event, once each. Runs every ten minutes. */
class SendEventReminders extends Command
{
    protected $signature = 'events:reminders';

    protected $description = 'Remind registered people a day and an hour before an event';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        foreach (['day' => [now()->addHours(1)->addMinutes(10), now()->addDay()], 'hour' => [now(), now()->addHour()]] as $which => [$from, $to]) {
            $column = 'reminded_'.$which.'_at';
            $due = EventRegistration::with(['event', 'user'])->where('status', 'registered')->whereNull($column)
                ->whereHas('event', fn ($q) => $q->whereNotNull('published_at')->whereBetween('starts_at', [$from, $to]))->get();
            foreach ($due as $registration) {
                $event = $registration->event;
                $when = $event->starts_at->setTimezone((string) config('app.timezone'))->format('D j M, H:i');
                $notifier->send($registration->user, Category::Applications, ($which === 'day' ? 'Tomorrow: ' : 'In an hour: ').$event->title,
                    $when.($event->online ? ' · online' : ' · '.$event->location), '/events/'.$event->slug, 'Event details', urgent: $which === 'hour');
                $registration->update([$column => now()] + ($which === 'hour' ? ['reminded_day_at' => $registration->reminded_day_at ?? now()] : []));
                $sent++;
            }
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
