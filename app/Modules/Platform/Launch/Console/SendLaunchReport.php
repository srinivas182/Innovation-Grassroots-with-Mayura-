<?php

namespace App\Modules\Platform\Launch\Console;

use App\Models\User;
use App\Modules\Platform\Launch\Http\LaunchController;
use App\Modules\Platform\Launch\LaunchReport;
use App\Modules\Platform\Launch\Mail\LaunchReportMail;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** S18.3 Every morning during hypercare: the launch report to the client's list and to staff. */
class SendLaunchReport extends Command
{
    protected $signature = 'launch:daily-report {--force : Send even outside the 14 days after go-live}';

    protected $description = 'Send the daily launch report during the two weeks after go-live';

    public function handle(Notifier $notifier): int
    {
        if (! LaunchController::inHypercare() && ! $this->option('force')) {
            $this->line('Not in the 14 days after go-live; nothing sent.');

            return self::SUCCESS;
        }
        $live = LaunchController::settings()['live_on'];
        $day = $live === null ? 1 : (int) now('Africa/Johannesburg')->startOfDay()->diffInDays(now()->parse($live, 'Africa/Johannesburg')->startOfDay(), true) + 1;
        $sections = LaunchReport::build();
        $attention = LaunchReport::needsAttention($sections);

        foreach (LaunchController::settings()['report_to'] as $email) {
            Mail::to($email)->send(new LaunchReportMail($sections, $day, $attention));
        }
        $summary = $attention === 0 ? 'All clear.' : implode(', ', array_column(array_filter($sections, fn (array $s): bool => $s['attention']), 'title'));
        foreach (User::role(['admin', 'moderator'])->get() as $staff) {
            $notifier->send($staff, Category::Account, "Launch day {$day}: ".($attention === 0 ? 'all clear' : "{$attention} to look at"), $summary, '/admin/launch', 'Open Launch');
        }
        $this->info("Sent the day {$day} report ({$attention} sections need attention).");

        return self::SUCCESS;
    }
}
