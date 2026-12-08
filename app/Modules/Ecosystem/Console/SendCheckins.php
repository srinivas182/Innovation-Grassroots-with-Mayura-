<?php

namespace App\Modules\Ecosystem\Console;

use App\Models\User;
use App\Modules\Ecosystem\Models\CheckinSurvey;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/**
 * S11.2 Opens the day-7 and day-30 check-ins for people who joined that long ago and tells them in
 * the app. Runs daily; people who joined more than two weeks before a check-in was due are skipped,
 * so switching this on later does not survey everyone at once. Staff are not surveyed.
 */
class SendCheckins extends Command
{
    public const WINDOW_DAYS = 14;

    protected $signature = 'checkins:send';

    protected $description = 'Open the day-7 and day-30 check-in surveys and notify the people they are for';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        foreach (CheckinSurvey::DAYS as $day) {
            $users = User::query()
                ->where('created_at', '<=', now()->subDays($day))
                ->where('created_at', '>', now()->subDays($day + self::WINDOW_DAYS))
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'moderator']))
                ->whereNotExists(fn ($q) => $q->from('checkin_surveys')->whereColumn('checkin_surveys.user_id', 'users.id')->where('day', $day))
                ->get();
            foreach ($users as $user) {
                CheckinSurvey::create(['user_id' => $user->id, 'day' => $day]);
                $notifier->send($user, Category::Account, $day === 7 ? 'How is your first week going?' : 'One month in: how is it going?', 'Three quick questions help us make Grassroots Enterprise better for you.', '/check-in', 'Answer');
                $sent++;
            }
        }
        $this->info("Opened {$sent} check-ins.");

        return self::SUCCESS;
    }
}
