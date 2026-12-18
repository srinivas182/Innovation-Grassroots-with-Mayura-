<?php

namespace App\Modules\Ecosystem\Console;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S22.4 On the 1st of each month: draft payout runs for last month in every chapter with rewards switched on. */
class BuildAmbassadorPayouts extends Command
{
    protected $signature = 'ambassadors:payout-runs {--month= : Y-m, defaults to last month}';

    protected $description = 'Draft ambassador payout runs for staff to approve';

    public function handle(Notifier $notifier): int
    {
        $month = (string) ($this->option('month') ?: now('Africa/Johannesburg')->subMonthNoOverflow()->format('Y-m'));
        $built = 0;
        foreach (ChapterReward::where('enabled', true)->pluck('organisation_id') as $id) {
            $chapter = Organisation::find($id);
            $run = $chapter === null ? null : AmbassadorRewards::buildRun($chapter, $month);
            if ($run === null) {
                continue;
            }
            $built++;
            foreach (User::role('admin')->get() as $admin) {
                $notifier->send($admin, Category::Account, 'Ambassador payouts to approve: '.$chapter->name,
                    $run->lines()->count().' ambassadors, R'.number_format($run->total, 0, '.', ' ').' for '.$run->label().'.', '/admin/ambassador-payouts?run='.$run->id, 'Review the run');
            }
        }
        $this->info("Built {$built} runs for {$month}.");

        return self::SUCCESS;
    }
}
