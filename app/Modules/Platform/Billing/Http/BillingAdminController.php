<?php

namespace App\Modules\Platform\Billing\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\BillingSettings;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\Payment;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Back office: payment methods, plans, coupons, invoices, failed payments, seller and VAT details. Administrators only. */
class BillingAdminController extends Controller
{
    public const TABS = ['overview', 'methods', 'plans', 'coupons', 'invoices', 'settings'];

    public function index(Request $request, DocumentStorage $storage): Response
    {
        Gate::authorize('admin');
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'overview';
        if ($request->query('tab') === 'failed') {
            $tab = 'overview';
        }
        $data = ['tab' => $tab];

        $data += match ($tab) {
            'methods' => ['methods' => PaymentMethod::orderBy('sort')->get()->map(fn (PaymentMethod $m): array => [
                'key' => $m->key, 'label' => $m->label, 'enabled' => $m->enabled, 'mode' => $m->mode, 'configured' => $m->isConfigured(),
                'fields' => collect(PaymentMethod::FIELDS[$m->key] ?? [])->map(fn (array $f, string $name): array => [
                    'name' => $name, 'label' => $f[0], 'secret' => $f[1],
                    'value' => $f[1] ? ($m->credential($name) !== '' ? '••••'.substr($m->credential($name), -4) : '') : $m->credential($name),
                ])->values(),
                'notifyUrl' => route('platform.billing.notify', $m->key),
            ])],
            'plans' => ['plans' => Plan::orderBy('sort')->get()->map(fn (Plan $p): array => $p->only(['key', 'name', 'audience', 'interval', 'price_cents', 'licence', 'features', 'active'])),
                'audiences' => Plan::AUDIENCES, 'intervals' => Plan::INTERVALS],
            'coupons' => ['coupons' => Coupon::latest('id')->get()->map(fn (Coupon $c): array => $c->only(['id', 'code', 'description', 'percent_off', 'amount_off_cents', 'plan_keys', 'max_redemptions', 'redemptions', 'active'])
                + ['expires' => $c->expires_at?->toDateString()]), 'planKeys' => Plan::orderBy('sort')->pluck('name', 'key')],
            'invoices' => ['invoices' => Invoice::with('user:id,name,email')->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->limit(200)->get()
                ->map(fn (Invoice $i): array => [
                    'reference' => $i->reference, 'number' => $i->number, 'description' => $i->description, 'total' => $i->total_cents, 'status' => $i->status,
                    'method' => $i->payment_method, 'customer' => $i->user->name, 'email' => $i->user->email, 'created' => $i->created_at->toFormattedDateString(),
                    'proofUrl' => ($doc = $i->proof_document_id !== null ? Document::find($i->proof_document_id) : null) !== null ? $storage->temporaryLink($doc) : null,
                ]), 'status' => $request->query('status')],
            'settings' => ['settings' => BillingSettings::all(), 'note' => SiteSettings::get('pricing')['note'] ?? ''],
            default => [
                'failed' => Payment::where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(50)->get()
                    ->map(fn (Payment $p): array => ['id' => $p->id, 'method' => $p->payment_method, 'amount' => $p->amount_cents, 'message' => $p->message,
                        'at' => $p->created_at->diffForHumans(), 'invoice' => Invoice::whereKey($p->invoice_id)->value('reference')]),
                'awaitingEft' => Invoice::where('status', 'open')->where('payment_method', 'eft')->count(),
                'revenue30' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', now()->subDays(30))->sum('total_cents'),
                'active' => Subscription::where('status', 'active')->count(),
                'pastDue' => Subscription::where('status', 'past_due')->count(),
                'methodsOn' => PaymentMethod::where('enabled', true)->count(),
            ],
        };

        return Inertia::render('admin/billing/index', $data);
    }

    public function updateMethod(Request $request, PaymentMethod $method): RedirectResponse
    {
        Gate::authorize('admin');
        $fields = PaymentMethod::FIELDS[$method->key] ?? [];
        $rules = ['enabled' => ['boolean'], 'mode' => ['required', Rule::in(['sandbox', 'live'])], 'label' => ['required', 'string', 'max:60']];
        foreach (array_keys($fields) as $name) {
            $rules['credentials.'.$name] = ['nullable', 'string', 'max:300'];
        }
        $data = $request->validate($rules);

        $credentials = $method->credentials ?? [];
        foreach ($fields as $name => [$label, $secret]) {
            $value = trim((string) ($data['credentials'][$name] ?? ''));
            // Masked secrets come back as "••••1234": keep the stored value unless a new one is typed.
            if ($value !== '' && ! str_starts_with($value, '••••')) {
                $credentials[$name] = $value;
            } elseif (! $secret) {
                $credentials[$name] = $value;
            }
        }
        $method->fill(['enabled' => $request->boolean('enabled'), 'mode' => $data['mode'], 'label' => $data['label']]);
        $method->credentials = $credentials;
        if ($method->enabled && ! $method->isConfigured()) {
            return back()->withErrors(['method' => 'Fill in every credential before switching '.$method->label.' on.']);
        }
        $method->save();
        app(RecordAuditEvent::class)->handle('billing.method_updated', $method, [], ['enabled' => $method->enabled, 'mode' => $method->mode, 'fields_changed' => array_keys($credentials)]);

        return back()->with('status', 'method-saved');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'price' => ['required', 'numeric', 'min:0', 'max:10000000'], 'active' => ['boolean'],
            'features' => ['nullable', 'array', 'max:10'], 'features.*' => ['string', 'max:120'],
        ]);
        $before = $plan->only(['name', 'price_cents', 'active']);
        $plan->update(['name' => $data['name'], 'price_cents' => (int) round((float) $data['price'] * 100), 'active' => $request->boolean('active'),
            'features' => array_values(array_filter($data['features'] ?? []))]);
        app(RecordAuditEvent::class)->handle('billing.plan_updated', $plan, $before, $plan->only(['name', 'price_cents', 'active']));

        return back()->with('status', 'plan-saved');
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('coupons', 'code')],
            'description' => ['nullable', 'string', 'max:200'],
            'percent_off' => ['nullable', 'required_without:amount_off', 'integer', 'min:1', 'max:100'],
            'amount_off' => ['nullable', 'required_without:percent_off', 'numeric', 'min:1'],
            'plan_keys' => ['nullable', 'array'], 'plan_keys.*' => [Rule::exists('plans', 'key')],
            'max_redemptions' => ['nullable', 'integer', 'min:1'], 'expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        $coupon = Coupon::create([
            'code' => Str::upper($data['code']), 'description' => $data['description'] ?? null, 'percent_off' => $data['percent_off'] ?? null,
            'amount_off_cents' => isset($data['amount_off']) ? (int) round((float) $data['amount_off'] * 100) : null,
            'plan_keys' => $data['plan_keys'] ?? null, 'max_redemptions' => $data['max_redemptions'] ?? null, 'expires_at' => $data['expires_at'] ?? null,
        ]);
        app(RecordAuditEvent::class)->handle('billing.coupon_created', $coupon);

        return back();
    }

    public function toggleCoupon(Coupon $coupon): RedirectResponse
    {
        Gate::authorize('admin');
        $coupon->update(['active' => ! $coupon->active]);

        return back();
    }

    /** Confirms a bank transfer that has arrived in the account. */
    public function confirm(Request $request, Invoice $invoice, Billing $billing): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless($invoice->status === 'open', 422);
        $data = $request->validate(['bank_reference' => ['required', 'string', 'max:120']]);
        /** @var User $admin */
        $admin = $request->user();
        $billing->paid($invoice, 'eft', 'EFT '.$data['bank_reference'].' confirmed by '.$admin->name);
        app(RecordAuditEvent::class)->handle('billing.eft_confirmed', $invoice, [], ['bank_reference' => $data['bank_reference']]);

        return back();
    }

    public function void(Invoice $invoice): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless($invoice->status === 'open', 422);
        $invoice->update(['status' => 'void']);
        app(RecordAuditEvent::class)->handle('billing.invoice_voided', $invoice);

        return back();
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'], 'registration_number' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:30'],
            'vat_registered' => ['boolean'], 'vat_number' => ['nullable', 'required_if:vat_registered,true', 'digits:10', 'starts_with:4'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:30'], 'prices_include_vat' => ['boolean'],
            'invoice_prefix' => ['required', 'alpha_dash', 'max:10'],
            'bank_name' => ['nullable', 'string', 'max:80'], 'account_name' => ['nullable', 'string', 'max:120'], 'account_number' => ['nullable', 'digits_between:6,16'],
            'branch_code' => ['nullable', 'digits_between:4,8'], 'account_type' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['vat_number.digits' => 'A South African VAT number has 10 digits and starts with 4.']);
        $before = BillingSettings::all();
        $note = $data['note'] ?? null;
        unset($data['note']);
        SiteSettings::set('billing', array_merge($data, ['vat_registered' => $request->boolean('vat_registered'), 'prices_include_vat' => $request->boolean('prices_include_vat')]));
        SiteSettings::set('pricing', ['note' => $note]);
        app(RecordAuditEvent::class)->handle('billing.settings_changed', null, $before, BillingSettings::all());

        return back()->with('status', 'settings-saved');
    }
}
