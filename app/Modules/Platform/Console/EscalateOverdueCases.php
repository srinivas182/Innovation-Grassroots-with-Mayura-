<?php

namespace App\Modules\Platform\Console;

use App\Models\User;
use App\Modules\Platform\Models\CaseNote;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** Hourly: cases past their target time are escalated once and administrators are alerted. */
class EscalateOverdueCases extends Command
{
    protected $signature = 'cases:escalate-overdue';

    protected $description = 'Escalate cases that are past their target time';

    public function handle(Notifier $notifier): int
    {
        $cases = SafeguardingCase::whereIn('status', ['open', 'in_progress'])->whereNull('escalated_at')->where('due_at', '<', now())->get();
        $admins = User::role('admin')->get();

        foreach ($cases as $case) {
            $case->update(['status' => 'escalated', 'escalated_at' => now()]);
            CaseNote::create(['case_id' => $case->id, 'kind' => 'escalated', 'body' => 'Escalated automatically: past the target time.']);
            foreach ($admins as $admin) {
                $notifier->send($admin, $case->kind === 'safeguarding' ? Category::Safeguarding : Category::Account,
                    'Overdue '.(SafeguardingCase::KINDS[$case->kind] ?? 'case').' #'.$case->id, $case->reasonLabel(), '/admin/cases/'.$case->id, 'Open case', urgent: true);
            }
        }
        $this->info("Escalated {$cases->count()} cases.");

        return self::SUCCESS;
    }
}
