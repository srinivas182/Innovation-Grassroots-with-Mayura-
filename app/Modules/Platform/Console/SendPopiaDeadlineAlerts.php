<?php

namespace App\Modules\Platform\Console;

use App\Models\User;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** ★ S7-A2 Alerts administrators 3 days before a POPIA request's deadline, once. Runs daily. */
class SendPopiaDeadlineAlerts extends Command
{
    protected $signature = 'popia:deadline-alerts';

    protected $description = 'Alert administrators 3 days before a POPIA request is due';

    public function handle(Notifier $notifier): int
    {
        $due = SafeguardingCase::where('kind', 'popia')->whereIn('status', SafeguardingCase::ACTIVE)->whereNull('deadline_alerted_at')
            ->whereNotNull('due_at')->where('due_at', '<=', now()->addDays(3))->get();
        $admins = User::role('admin')->get();
        foreach ($due as $case) {
            $when = $case->due_at?->setTimezone((string) config('app.timezone'))->format('j M Y');
            foreach ($admins as $admin) {
                $notifier->send($admin, Category::Safeguarding, 'POPIA request #'.$case->id.' is due '.$when,
                    (SafeguardingCase::POPIA_REASONS[$case->reason] ?? $case->reason).'. Close it before the legal deadline.', '/admin/cases/'.$case->id, 'Open the request', urgent: true);
            }
            $case->update(['deadline_alerted_at' => now()]);
        }
        $this->info('Alerted on '.$due->count().' requests.');

        return self::SUCCESS;
    }
}
