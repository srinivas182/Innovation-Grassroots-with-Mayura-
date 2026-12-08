<?php

namespace App\Modules\Platform\Launch\Console;

use App\Models\User;
use App\Modules\Platform\Launch\Backups;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S11.3 Nightly backup (01:30) and restore test (02:30). Administrators are alerted when either fails. */
class RunBackup extends Command
{
    protected $signature = 'backup:run {--verify : Test-restore the newest backup instead of making one}';

    protected $description = 'Back up the database and uploads, or test-restore the newest backup';

    public function handle(Backups $backups, Notifier $notifier): int
    {
        $run = $this->option('verify') ? $backups->verify() : $backups->run();
        if ($run->status === 'ok') {
            $this->info(($run->kind === 'verify' ? 'Restore test passed: ' : 'Backup saved: ').($run->message ?? $run->path));

            return self::SUCCESS;
        }
        $this->error(($run->kind === 'verify' ? 'Restore test failed: ' : 'Backup failed: ').$run->message);
        foreach (User::role('admin')->get() as $admin) {
            $notifier->send($admin, Category::Account, $run->kind === 'verify' ? 'Backup restore test failed' : 'Nightly backup failed', (string) $run->message, '/admin/status', 'Open system status', urgent: true);
        }

        return self::FAILURE;
    }
}
