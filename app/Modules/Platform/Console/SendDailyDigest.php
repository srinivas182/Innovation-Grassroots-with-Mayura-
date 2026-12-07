<?php

namespace App\Modules\Platform\Console;

use App\Models\User;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** One email a day with unread notifications, for people who chose the daily summary. */
class SendDailyDigest extends Command
{
    protected $signature = 'notifications:daily-digest';

    protected $description = 'Email the daily summary of unread notifications';

    public function handle(): int
    {
        $sent = 0;
        User::where('daily_digest', true)->chunkById(200, function ($users) use (&$sent): void {
            foreach ($users as $user) {
                /** @var User $user */
                $items = UserNotification::where('user_id', $user->id)->whereNull('read_at')
                    ->when($user->last_digest_at, fn ($q, $at) => $q->where('created_at', '>', $at))
                    ->latest('id')->limit(30)->get();
                if ($items->isNotEmpty()) {
                    $lines = $items->map(fn (UserNotification $n): string => '• '.$n->title)->implode("\n");
                    Mail::raw("Your Grassroots Enterprise summary:\n\n{$lines}\n\n".url('/notifications'), fn ($m) => $m->to($user->email)->subject('Your daily summary'));
                    $sent++;
                }
                $user->forceFill(['last_digest_at' => now()])->save();
            }
        });
        $this->info("Sent {$sent} summaries.");

        return self::SUCCESS;
    }
}
