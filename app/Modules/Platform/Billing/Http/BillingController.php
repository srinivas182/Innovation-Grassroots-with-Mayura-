<?php

namespace App\Modules\Platform\Billing\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\FundingReport;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\BillingSettings;
use App\Modules\Platform\Billing\Gateways\Checkout;
use App\Modules\Platform\Billing\Gateways\GatewayManager;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Plans, checkout, invoices and cancelling, for the people who pay. */
class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('billing/index', [
            'subscriptions' => Subscription::with(['plan', 'organisation:id,name'])->where('user_id', $user->id)->whereIn('status', ['active', 'past_due', 'pending'])->latest('id')->get()
                ->map(fn (Subscription $s): array => [
                    'id' => $s->id, 'plan' => $s->plan->name, 'organisation' => $s->organisation?->name, 'status' => $s->status, 'method' => $s->payment_method,
                    'ends' => $s->current_period_end?->format('j M Y'), 'cancelling' => $s->cancel_at_period_end, 'recurring' => $s->plan->isRecurring(),
                    'savedCard' => $s->gateway_token !== null,
                ]),
            'invoices' => Invoice::where('user_id', $user->id)->latest('id')->limit(50)->get()->map(fn (Invoice $i): array => $this->invoiceRow($i)),
            'plans' => $this->plansFor($user)->map(fn (Plan $p): array => $this->planRow($p))->values(),
            'organisations' => $this->adminOrganisations($user),
        ]);
    }

    public function checkout(Request $request, Plan $plan, GatewayManager $gateways): Response|RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($plan->active, 404);
        self::guardMinors($user, $plan);
        $organisation = $this->organisationFor($request, $user, $plan);
        $coupon = null;
        $couponError = null;
        if ($request->filled('coupon')) {
            $coupon = Coupon::where('code', Str::upper(trim((string) $request->query('coupon'))))->first();
            $couponError = $coupon === null ? 'We do not know that code.' : $coupon->problemFor($plan);
            if ($couponError !== null) {
                $coupon = null;
            }
        }
        $discount = $coupon?->discountOn($plan->price_cents) ?? 0;

        $venture = $this->ventureFor($request, $user, $plan);

        return Inertia::render('billing/checkout', [
            'plan' => $this->planRow($plan),
            'organisation' => $organisation?->only(['slug', 'name']),
            'venture' => $venture?->only(['slug', 'name']),
            'amounts' => BillingSettings::split($plan->price_cents - $discount) + ['discount' => $discount, 'price' => $plan->price_cents],
            'vat' => ['registered' => (bool) BillingSettings::all()['vat_registered'], 'rate' => BillingSettings::vatRate()],
            'coupon' => $coupon?->code, 'couponError' => $couponError,
            'methods' => $gateways->available()->map(fn (PaymentMethod $m): array => [
                'key' => $m->key, 'label' => $m->label, 'saveCard' => $plan->isRecurring() && $gateways->make($m)->supportsTokens(), 'test' => ! $m->isLive() && $m->key !== 'eft',
            ]),
        ]);
    }

    public function pay(Request $request, Plan $plan, Billing $billing, GatewayManager $gateways): HttpResponse
    {
        $user = $this->user($request);
        abort_unless($plan->active, 404);
        self::guardMinors($user, $plan);
        $organisation = $this->organisationFor($request, $user, $plan);
        $data = $request->validate([
            'method' => ['required', Rule::in($gateways->available()->pluck('key')->all())],
            'coupon' => ['nullable', 'string', 'max:40'],
            'save_card' => ['boolean'],
        ], ['method.in' => 'Choose a payment method.']);
        $coupon = filled($data['coupon'] ?? null) ? Coupon::where('code', Str::upper(trim((string) $data['coupon'])))->first() : null;
        if ($coupon !== null && $coupon->problemFor($plan) !== null) {
            $coupon = null;
        }

        $invoice = $billing->start($user, $plan, $organisation, $coupon, $this->ventureFor($request, $user, $plan)?->id);
        if ($invoice->total_cents === 0) {
            $billing->paid($invoice, 'coupon');

            return to_route('platform.billing.invoice', $invoice)->with('status', 'paid');
        }

        return $this->redirectToGateway($request, $invoice, (string) $data['method'], $request->boolean('save_card', true), $gateways);
    }

    public function invoice(Request $request, Invoice $invoice, GatewayManager $gateways): Response
    {
        $user = $this->owner($request, $invoice);

        return Inertia::render('billing/invoice', [
            'invoice' => $this->invoiceRow($invoice) + [
                'seller' => $invoice->seller, 'buyer' => $invoice->buyer, 'vatRegistered' => $invoice->vat_registered, 'vatRate' => (float) $invoice->vat_rate,
                'price' => $invoice->price_cents, 'discount' => $invoice->discount_cents, 'subtotal' => $invoice->subtotal_cents, 'vat' => $invoice->vat_cents,
                'date' => $invoice->created_at->format('j M Y'), 'due' => $invoice->due_at->format('j M Y'), 'paid' => $invoice->paid_at?->format('j M Y'),
                'proof' => $invoice->proof_document_id !== null,
            ],
            'bank' => array_intersect_key(BillingSettings::all(), array_flip(['bank_name', 'account_name', 'account_number', 'branch_code', 'account_type'])),
            'methods' => $invoice->status === 'open' ? $gateways->available()->map(fn (PaymentMethod $m): array => ['key' => $m->key, 'label' => $m->label]) : [],
            'isOwner' => $invoice->user_id === $user->id,
            'cancelled' => $request->boolean('cancelled'),
        ]);
    }

    /** Pay an open invoice (for example a renewal) with any method. */
    public function payInvoice(Request $request, Invoice $invoice, GatewayManager $gateways): HttpResponse
    {
        $this->owner($request, $invoice);
        abort_unless($invoice->status === 'open', 422);
        $data = $request->validate(['method' => ['required', Rule::in($gateways->available()->pluck('key')->all())], 'save_card' => ['boolean']]);

        return $this->redirectToGateway($request, $invoice, (string) $data['method'], $request->boolean('save_card', true), $gateways);
    }

    public function uploadProof(Request $request, Invoice $invoice, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->owner($request, $invoice);
        abort_unless($invoice->status === 'open', 422);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,png,jpg,jpeg']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $document = $storage->store($file, $invoice, $user);
        $invoice->update(['proof_document_id' => $document->id, 'payment_method' => 'eft']);
        foreach (User::role('admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Account, 'Proof of payment: '.$invoice->number, $user->name.' · R'.number_format($invoice->total_cents / 100, 2), '/admin/billing?tab=invoices', 'Confirm');
        }

        return back()->with('status', 'proof-uploaded');
    }

    public function cancel(Request $request, Subscription $subscription, Billing $billing): RedirectResponse
    {
        abort_unless($subscription->user_id === $this->user($request)->id, 403);
        $billing->cancel($subscription);

        return back()->with('status', 'subscription-cancelled');
    }

    public function resume(Request $request, Subscription $subscription, Billing $billing): RedirectResponse
    {
        abort_unless($subscription->user_id === $this->user($request)->id && $subscription->status === 'active', 403);
        $billing->resume($subscription);

        return back();
    }

    private function redirectToGateway(Request $request, Invoice $invoice, string $method, bool $saveCard, GatewayManager $gateways): HttpResponse
    {
        $gateway = $gateways->for($method);
        $invoice->update(['payment_method' => $method]);
        try {
            $checkout = $gateway->checkout($invoice, $this->user($request), [
                'return' => route('platform.billing.invoice', $invoice), 'cancel' => route('platform.billing.invoice', ['invoice' => $invoice, 'cancelled' => 1]),
                'notify' => route('platform.billing.notify', $method),
            ], $saveCard && $invoice->plan?->isRecurring() === true);
        } catch (Throwable $e) {
            report($e);

            return to_route('platform.billing.invoice', $invoice)->withErrors(['method' => 'We could not reach the payment provider. Please try another method.']);
        }

        return $checkout->method === 'POST'
            ? Inertia::render('billing/redirect', ['url' => $checkout->url, 'fields' => $checkout->fields])->toResponse($request)
            : Inertia::location($checkout->url);
    }

    private function organisationFor(Request $request, User $user, Plan $plan): ?Organisation
    {
        if (! in_array($plan->audience, ['organisation', 'corporate'], true)) {
            abort_if($plan->audience === 'investor' && ! $user->hasRole('investor'), 403, 'Investor plans are for investors.');
            // S7-D2 decision 3: the premium report is sold only once 30 rounds have been checked.
            abort_if($plan->audience === 'funding_report' && ! FundingReport::onSale(), 404);

            return null;
        }
        $organisation = Organisation::where('slug', (string) $request->input('organisation'))->first();
        abort_if($organisation === null || ! $organisation->isAdmin($user), 403, 'Choose an organisation you manage.');

        return $organisation;
    }

    /** The listing package is bought for one venture, by one of its founders (S6-C2). */
    private function ventureFor(Request $request, User $user, Plan $plan): ?Venture
    {
        if ($plan->audience !== 'venture_listing') {
            return null;
        }
        $venture = Venture::where('slug', (string) $request->input('venture'))->first();
        abort_if($venture === null || ! $venture->isFounder($user), 403, 'Choose a venture you founded.');

        return $venture;
    }

    /** @return Collection<int, Plan> */
    private function plansFor(User $user): Collection
    {
        $audiences = array_filter([
            $user->hasRole('investor') ? 'investor' : null,
            $this->adminOrganisations($user) !== [] ? 'organisation' : null,
            $this->adminOrganisations($user) !== [] ? 'corporate' : null,
            'idea_buyer', 'provider',
            $user->hasAnyRole(['founder', 'student']) ? 'listing' : null,
            FundingReport::onSale() ? 'funding_report' : null,
        ]);

        return Plan::where('active', true)->whereIn('audience', $audiences)->orderBy('sort')->get();
    }

    /** @return list<array{slug: string, name: string}> */
    private function adminOrganisations(User $user): array
    {
        return $user->organisations()->wherePivot('role', 'admin')->get(['organisations.slug', 'organisations.name'])
            ->map(fn (Organisation $o): array => ['slug' => $o->slug, 'name' => $o->name])->values()->all();
    }

    /** @return array<string, mixed> */
    private function planRow(Plan $p): array
    {
        return ['key' => $p->key, 'name' => $p->name, 'audience' => $p->audience, 'audienceLabel' => Plan::AUDIENCES[$p->audience] ?? $p->audience,
            'interval' => $p->interval, 'intervalLabel' => Plan::INTERVALS[$p->interval] ?? $p->interval, 'price' => $p->price_cents, 'features' => $p->features ?? []];
    }

    /** @return array<string, mixed> */
    private function invoiceRow(Invoice $i): array
    {
        return ['reference' => $i->reference, 'number' => $i->number, 'description' => $i->description, 'total' => $i->total_cents, 'status' => $i->status,
            'method' => $i->payment_method, 'kind' => $i->kind, 'created' => $i->created_at->format('j M Y')];
    }

    private function owner(Request $request, Invoice $invoice): User
    {
        $user = $this->user($request);
        abort_unless($invoice->user_id === $user->id || $user->can('admin'), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /**
     * QA E2E-50 Paid memberships that involve contracts (investing, buying ideas under NDA, organisation licences)
     * are for adults. Under-18s are told why instead.
     */
    public static function guardMinors(User $user, Plan $plan): void
    {
        if ($user->date_of_birth !== null && $user->date_of_birth->age < 18 && in_array($plan->audience, ['investor', 'idea_buyer', 'organisation', 'corporate', 'provider'], true)) {
            abort(403, 'This membership is for people aged 18 and over, because it involves signing contracts.');
        }
    }
}
