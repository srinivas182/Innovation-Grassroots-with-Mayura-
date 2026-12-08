<?php

namespace App\Modules\Platform\Console;

use App\Models\User;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** Sends notifications held back during quiet hours. Runs at 07:00 SAST (S17.2). */
class SendHeldNotifications extends Command
{
    protected $signature = 'notifications:send-held';

    protected $description = 'Send email, SMS and WhatsApp notifications held during quiet hours';

    public function handle(Notifier $notifier): int
    {
        $count = 0;
        UserNotification::whereNotNull('pending_channels')->orderBy('id')->chunkById(200, function ($rows) use ($notifier, &$count): void {
            foreach ($rows as $notification) {
                /** @var UserNotification $notification */
                $user = User::find($notification->user_id);
                if ($user !== null) {
                    $notifier->deliver($user, $notification, $notification->pending_channels ?? []);
                    $count++;
                }
            }
        });
        $this->info("Sent {$count} held notifications.");

        return self::SUCCESS;
    }
}
