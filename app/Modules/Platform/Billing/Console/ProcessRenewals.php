<?php

namespace App\Modules\Platform\Billing\Console;

use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Gateways\GatewayManager;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;
use Throwable;

/**
 * Daily: renewal invoices 7 days ahead; saved cards charged on the renewal date; failed renewals
 * retried on days 1, 3 and 5 with a WhatsApp reminder each time, then the subscription expires.
 * Cancelled subscriptions end with their paid period.
 */
class ProcessRenewals extends Command
{
    protected $signature = 'billing:renewals';

    protected $description = 'Create renewal invoices, charge saved cards, retry failures and end cancelled subscriptions';

    public function handle(Billing $billing, GatewayManager $gateways, Notifier $notifier): int
    {
        $subscriptions = Subscription::with(['plan', 'user', 'organisation'])->where('status', 'active')->orWhere('status', 'past_due')->get();
        foreach ($subscriptions as $s) {
            $end = $s->current_period_end;
            if ($end === null || ! $s->plan->isRecurring()) {
                if ($end !== null && $end->isPast() && $s->status === 'active') {
                    $billing->expire($s);
                }

                continue;
            }
            if ($s->cancel_at_period_end) {
                if ($end->isPast()) {
                    $billing->expire($s, 'cancelled');
                }

                continue;
            }
            if ($end->gt(now()->addDays(7))) {
                continue;
            }

            $invoice = $billing->renewalInvoice($s);
            if ($invoice->status === 'paid') {
                continue;
            }
            $isNew = $invoice->wasRecentlyCreated;
            if ($end->isFuture()) {
                if ($isNew) {
                    $notifier->send($s->user, Category::Account, 'Renewal due: '.$s->plan->name,
                        'R'.number_format($invoice->total_cents / 100, 2).' on '.$end->toFormattedDateString().($s->gateway_token ? '. We will charge your saved card.' : '.'),
                        '/billing/invoices/'.$invoice->reference, 'View', urgent: $s->gateway_token === null);
                }

                continue;
            }

            // The period has ended and the renewal is unpaid. The first try is on the renewal date;
            // retries follow on days 1, 3 and 5. After the last retry the subscription expires.
            if ($s->next_retry_at !== null && $s->next_retry_at->isFuture()) {
                continue;
            }
            $isRetry = $s->next_retry_at !== null;

            $paid = false;
            if ($s->gateway_token !== null && $s->payment_method !== null) {
                try {
                    $gateway = $gateways->for($s->payment_method);
                    if ($gateway->supportsTokens()) {
                        $billing->record($invoice, $s->payment_method, $gateway->charge($s->gateway_token, $invoice, $s->user));
                        $paid = $invoice->fresh()?->status === 'paid';
                    }
                } catch (Throwable $e) {
                    $billing->failed($invoice, $s->payment_method, $e->getMessage());
                }
            }
            if ($paid) {
                continue;
            }

            $attempts = $s->failed_attempts + ($isRetry ? 1 : 0);
            if ($attempts >= count(Subscription::RETRY_DAYS)) {
                $billing->expire($s);
                $notifier->send($s->user, Category::Account, $s->plan->name.' has ended', 'The renewal was not paid. You can subscribe again at any time.', '/billing', 'See plans', urgent: true);

                continue;
            }
            $s->update(['status' => 'past_due', 'failed_attempts' => $attempts, 'next_retry_at' => $end->copy()->addDays(Subscription::RETRY_DAYS[$attempts])]);
            $notifier->send($s->user, Category::Account, 'Please renew '.$s->plan->name,
                'Your renewal is unpaid. We will try again on '.$end->copy()->addDays(Subscription::RETRY_DAYS[$attempts])->toFormattedDateString().'; access stops after the last try.',
                '/billing/invoices/'.$invoice->reference, 'Pay now', urgent: true);
        }
        $this->info('Renewals processed.');

        return self::SUCCESS;
    }
}
