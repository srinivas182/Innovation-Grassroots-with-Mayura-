<?php

namespace App\Modules\Platform\Billing;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Events\InvoicePaid;
use App\Modules\Platform\Billing\Gateways\GatewayResult;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\Payment;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates invoices, records payments (once only) and keeps subscriptions in step. */
class Billing
{
    public function __construct(private readonly Entitlements $entitlements, private readonly Notifier $notifier) {}

    /** A new subscription (or one-off purchase) waiting for its first payment. */
    public function start(User $user, Plan $plan, ?Organisation $organisation, ?Coupon $coupon, ?int $ventureId = null): Invoice
    {
        return DB::transaction(function () use ($user, $plan, $organisation, $coupon, $ventureId): Invoice {
            // S69 Paying again for the same thing (same person, plan, organisation or venture, discount) reopens the
            // unpaid invoice instead of making a second one.
            $open = Invoice::where('user_id', $user->id)->where('plan_id', $plan->id)->where('kind', 'new')->where('status', 'open')
                ->where('coupon_id', $coupon?->id)
                ->whereHas('subscription', fn ($s) => $s->where('status', 'pending')->where('organisation_id', $organisation?->id)->where('venture_id', $ventureId))
                ->latest('id')->first();
            if ($open !== null) {
                return $open;
            }
            $subscription = Subscription::create(['user_id' => $user->id, 'organisation_id' => $organisation?->id, 'venture_id' => $ventureId, 'plan_id' => $plan->id, 'status' => 'pending']);
            [$start, $end] = $this->period($plan, now());

            return $this->invoice($subscription, $plan, 'new', $coupon, $start, $end, now()->addDays(7));
        });
    }

    /** The next period's invoice for a subscription. */
    public function renewalInvoice(Subscription $subscription): Invoice
    {
        $open = $subscription->invoices()->where('kind', 'renewal')->where('status', 'open')->first();
        if ($open !== null) {
            return $open;
        }
        $from = $subscription->current_period_end ?? now();
        [$start, $end] = $this->period($subscription->plan, $from);

        return $this->invoice($subscription, $subscription->plan, 'renewal', null, $start, $end, $from);
    }

    /** Records a verified gateway result. Safe to call twice for the same payment. */
    public function record(Invoice $invoice, string $method, GatewayResult $result): void
    {
        if ($result->status === GatewayResult::PENDING) {
            return;
        }
        if ($result->status === GatewayResult::FAILED) {
            $this->failed($invoice, $method, $result->message ?? 'Payment failed', $result->gatewayReference);

            return;
        }
        if ($result->amountCents < $invoice->total_cents) {
            $this->failed($invoice, $method, 'Amount paid ('.$result->amountCents.') is less than the invoice ('.$invoice->total_cents.').', $result->gatewayReference);

            return;
        }
        $this->paid($invoice, $method, $result->gatewayReference, $result->token);
    }

    public function paid(Invoice $invoice, string $method, ?string $gatewayReference = null, ?string $token = null, ?User $confirmedBy = null): void
    {
        $done = DB::transaction(function () use ($invoice, $method, $gatewayReference, $token): bool {
            /** @var Invoice $fresh */
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === 'paid') {
                return false;
            }
            $fresh->update(['status' => 'paid', 'paid_at' => now(), 'payment_method' => $method]);
            Payment::create(['invoice_id' => $fresh->id, 'payment_method' => $method, 'gateway_reference' => $gatewayReference, 'status' => 'paid', 'amount_cents' => $fresh->total_cents]);
            if ($fresh->coupon_id !== null && $fresh->kind === 'new') {
                Coupon::whereKey($fresh->coupon_id)->increment('redemptions');
            }

            $subscription = $fresh->subscription;
            if ($subscription !== null) {
                $subscription->fill([
                    'status' => 'active', 'payment_method' => $method, 'failed_attempts' => 0, 'next_retry_at' => null,
                    'current_period_start' => $fresh->period_start, 'current_period_end' => $fresh->period_end,
                ]);
                if ($token !== null && $token !== '') {
                    $subscription->gateway_token = $token;
                }
                $subscription->save();
                $this->entitlements->grant($subscription->fresh(['plan', 'user', 'organisation']) ?? $subscription);
            }
            $invoice->setRawAttributes($fresh->getAttributes(), true);

            return true;
        });
        if (! $done) {
            return;
        }

        app(RecordAuditEvent::class)->handle('billing.invoice_paid', $invoice, [], ['method' => $method, 'total' => $invoice->total_cents]);
        event(new InvoicePaid($invoice));
        $this->notifier->send($invoice->user, Category::Account, 'Payment received: '.$invoice->description,
            'Invoice '.$invoice->number.' · R'.number_format($invoice->total_cents / 100, 2), '/billing/invoices/'.$invoice->reference, 'View invoice');
    }

    /** A failed payment: recorded, the person told, administrators alerted. */
    public function failed(Invoice $invoice, string $method, string $message, ?string $gatewayReference = null): void
    {
        Payment::create(['invoice_id' => $invoice->id, 'payment_method' => $method, 'gateway_reference' => $gatewayReference, 'status' => 'failed',
            'amount_cents' => $invoice->total_cents, 'message' => Str::limit($message, 290)]);
        app(RecordAuditEvent::class)->handle('billing.payment_failed', $invoice, [], ['method' => $method, 'message' => $message]);

        foreach (User::role('admin')->get() as $admin) {
            $this->notifier->send($admin, Category::Account, 'Payment failed: '.$invoice->number, $invoice->user->name.' · '.$method.' · '.$message, '/admin/billing?tab=failed', 'Review');
        }
        $this->notifier->send($invoice->user, Category::Account, 'Your payment did not go through', $invoice->description.'. Please try again or choose another method.',
            '/billing/invoices/'.$invoice->reference, 'Pay now', urgent: true);
    }

    /** Cancel at the end of the paid period (two clicks, no questions). */
    public function cancel(Subscription $subscription): void
    {
        if ($subscription->status === 'pending') {
            $subscription->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $subscription->invoices()->where('status', 'open')->update(['status' => 'void']);

            return;
        }
        $subscription->update(['cancel_at_period_end' => true, 'cancelled_at' => now()]);
        $subscription->invoices()->where('kind', 'renewal')->where('status', 'open')->update(['status' => 'void']);
        app(RecordAuditEvent::class)->handle('billing.subscription_cancelled', $subscription);
    }

    public function resume(Subscription $subscription): void
    {
        $subscription->update(['cancel_at_period_end' => false, 'cancelled_at' => null]);
    }

    public function expire(Subscription $subscription, string $status = 'expired'): void
    {
        $subscription->update(['status' => $status]);
        $subscription->invoices()->where('status', 'open')->update(['status' => 'void']);
        $this->entitlements->revoke($subscription);
        app(RecordAuditEvent::class)->handle('billing.subscription_'.$status, $subscription);
    }

    /** @return array{0: Carbon, 1: Carbon|null} */
    private function period(Plan $plan, Carbon $from): array
    {
        $start = $from->copy();

        return [$start, match ($plan->interval) {
            'month' => $start->copy()->addMonthNoOverflow(),
            'year' => $start->copy()->addYearNoOverflow(),
            default => match ($plan->key) {
                'featured_listing' => $start->copy()->addDays(90),
                // S7-D2: one quarter of premium access to the funding report.
                'funding_report' => $start->copy()->addMonthsNoOverflow(3),
                default => null,
            },
        }];
    }

    /**
     * S13.1 An invoice that is not for a plan, such as the success fee on money released to a venture.
     * Same seller details, VAT handling and sequential numbering as every other invoice.
     *
     * @param  array<string, string|null>  $buyer
     */
    public function oneOff(User $user, string $kind, string $description, int $priceCents, array $buyer, int $dueInDays = 14): Invoice
    {
        $settings = BillingSettings::all();
        $amounts = BillingSettings::split($priceCents);
        $invoice = Invoice::create([
            'reference' => strtoupper(Str::random(16)), 'user_id' => $user->id, 'kind' => $kind, 'description' => Str::limit($description, 200, ''),
            'price_cents' => $priceCents, 'discount_cents' => 0, 'subtotal_cents' => $amounts['subtotal'], 'vat_cents' => $amounts['vat'],
            'total_cents' => $amounts['total'], 'vat_rate' => BillingSettings::vatRate(), 'vat_registered' => (bool) $settings['vat_registered'],
            'seller' => array_intersect_key($settings, array_flip(['legal_name', 'registration_number', 'address', 'email', 'phone', 'vat_number'])),
            'buyer' => array_filter($buyer + ['contact' => $user->name, 'email' => $user->email]),
            'due_at' => now()->addDays($dueInDays),
        ]);
        $invoice->update(['number' => $settings['invoice_prefix'].'-'.now()->format('Y').'-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)]);
        app(RecordAuditEvent::class)->handle('billing.invoice_issued', $invoice, [], ['kind' => $kind, 'total' => $invoice->total_cents]);
        $this->notifier->send($user, Category::Account, 'New invoice: '.$invoice->description, 'Invoice '.$invoice->number.' · R'.number_format($invoice->total_cents / 100, 2).' due '.$invoice->due_at->format('j M Y'), '/billing/invoices/'.$invoice->reference, 'View and pay');

        return $invoice;
    }

    private function invoice(Subscription $subscription, Plan $plan, string $kind, ?Coupon $coupon, Carbon $start, ?Carbon $end, Carbon $due): Invoice
    {
        $settings = BillingSettings::all();
        $discount = $coupon?->discountOn($plan->price_cents) ?? 0;
        $amounts = BillingSettings::split($plan->price_cents - $discount);
        $user = $subscription->user;
        $organisation = $subscription->organisation;

        $invoice = Invoice::create([
            'reference' => strtoupper(Str::random(16)), 'user_id' => $user->id, 'organisation_id' => $organisation?->id, 'subscription_id' => $subscription->id,
            'plan_id' => $plan->id, 'coupon_id' => $coupon?->id, 'kind' => $kind,
            'description' => $plan->name.($end !== null ? ' · '.$start->format('j M Y').' to '.$end->format('j M Y') : ''),
            'price_cents' => $plan->price_cents, 'discount_cents' => $discount, 'subtotal_cents' => $amounts['subtotal'], 'vat_cents' => $amounts['vat'],
            'total_cents' => $amounts['total'], 'vat_rate' => BillingSettings::vatRate(), 'vat_registered' => (bool) $settings['vat_registered'],
            'seller' => array_intersect_key($settings, array_flip(['legal_name', 'registration_number', 'address', 'email', 'phone', 'vat_number'])),
            'buyer' => array_filter(['name' => $organisation->name ?? $user->name, 'contact' => $user->name, 'email' => $user->email,
                'registration' => $organisation?->registration_number]),
            'period_start' => $start, 'period_end' => $end, 'due_at' => $due,
        ]);
        $invoice->update(['number' => $settings['invoice_prefix'].'-'.now()->format('Y').'-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)]);

        return $invoice;
    }
}
