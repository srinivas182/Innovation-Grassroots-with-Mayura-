<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * S7-C1 From the 5th the founders are reminded about last month's update; after the 10th it is
 * late, and the founders, investors and mentor are told once.
 */
class SendUpdateReminders extends Command
{
    protected $signature = 'ventures:update-reminders';

    protected $description = 'Remind funded ventures about monthly updates and alert investors and mentors when one is late';

    public function handle(Notifier $notifier): int
    {
        $period = Updates::currentPeriod();
        $day = (int) now('Africa/Johannesburg')->format('j');
        $late = now()->gt(Updates::due($period));
        if (! $late && $day < 5) {
            return self::SUCCESS;
        }
        $kind = $late ? 'late' : 'reminder';
        $sent = 0;
        $ventures = Venture::whereIn('id', FundingRound::verified()->select('venture_id'))->get();
        foreach ($ventures as $venture) {
            if (! Updates::owes($venture, $period) || VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->exists()
                || DB::table('venture_update_alerts')->where(['venture_id' => $venture->id, 'period' => $period->toDateString(), 'kind' => $kind])->exists()) {
                continue;
            }
            DB::table('venture_update_alerts')->insert(['venture_id' => $venture->id, 'period' => $period->toDateString(), 'kind' => $kind, 'created_at' => now()]);
            $month = $period->format('F Y');
            $url = '/ventures/'.$venture->slug.'/updates';
            foreach (ReviewNotifications::founders($venture) as $founder) {
                $notifier->send($founder, Category::Funding, $late ? "Your {$month} update is late" : "Your {$month} update is due by the 10th",
                    $late ? 'Your investors and mentor have been told. Send it now to keep them informed.' : 'Revenue, customers, jobs, cash, highlights and asks. It takes five minutes.',
                    $url, 'Send the update', urgent: $late);
            }
            if ($late) {
                foreach (Updates::watchers($venture) as $person) {
                    $notifier->send($person, Category::Funding, "{$venture->name} has not sent the {$month} update",
                        'It was due on the 10th. We have reminded the founders.', '/investor/portfolio/'.$venture->slug, 'Open the investment');
                }
            }
            $sent++;
        }
        $this->info("{$sent} {$kind} notices.");

        return self::SUCCESS;
    }
}
