<?php

namespace App\Modules\Ecosystem\Console;

use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Console\Command;

/** Reminds founders 30 and 7 days before a supplier document expires (S5-D2). Runs daily. */
class SendSupplierExpiryReminders extends Command
{
    protected $signature = 'suppliers:expiry-reminders';

    protected $description = 'Remind founders before supplier-readiness documents expire';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        foreach (SupplierDocument::REMIND_DAYS as $days) {
            $column = 'reminded_'.$days.'_at';
            $documents = SupplierDocument::with('venture')->whereNotNull('expires_on')->whereNull($column)
                ->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays($days))->get();

            foreach ($documents as $document) {
                // A document already inside 7 days is not also sent the 30-day reminder.
                if ($days === 30 && $document->expires_on?->lte(today()->addDays(7))) {
                    $document->update(['reminded_30_at' => now()]);

                    continue;
                }
                $label = SupplierDocument::KINDS[$document->kind]['label'] ?? $document->kind;
                $when = $document->expires_on?->toFormattedDateString();
                foreach (ReviewNotifications::founders($document->venture) as $founder) {
                    $notifier->send($founder, Category::Ventures, $label.' expires '.$when,
                        'Upload the new one so '.$document->venture->name.' keeps its supplier-ready badge.',
                        '/ventures/'.$document->venture->slug.'/supplier', 'Update documents', urgent: $days === 7);
                }
                $document->update([$column => now()]);
                $sent++;
            }
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
