<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\PartnerApplication;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Partners\TradeSafeClient;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** S12.1 Admin → Investment partners: configure licensed partners and choose one per role. */
class PartnerAdminController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('admin');

        return Inertia::render('admin/partners', [
            'roles' => InvestmentPartner::ROLES,
            'drivers' => InvestmentPartner::DRIVERS,
            'assignments' => Partners::assignments(),
            'active' => collect(array_keys(InvestmentPartner::ROLES))->mapWithKeys(fn (string $r): array => [$r => Partners::active($r)?->id])->all(),
            'partners' => InvestmentPartner::orderBy('sort')->orderBy('id')->get()->map(fn (InvestmentPartner $p): array => [
                ...$p->only(['id', 'key', 'name', 'driver', 'roles', 'enabled', 'mode', 'fee_percent', 'fee_minimum', 'fee_note', 'regulator', 'licence_number', 'website', 'contact_email', 'payment_instructions', 'notes']),
                'configured' => $p->isConfigured(),
                'fields' => collect(InvestmentPartner::FIELDS[$p->driver] ?? [])->map(fn (array $f, string $name): array => [
                    'name' => $name, 'label' => $f[0], 'secret' => $f[1], 'optional' => $f[2],
                    'value' => $f[1] ? ($p->credential($name) !== '' ? '••••'.substr($p->credential($name), -4) : '') : $p->credential($name),
                ])->values(),
                'callbackUrl' => $p->driver === 'tradesafe' ? route('investing.escrow.callback', $p->key) : null,
                // S18.1 Checks before going live.
                'checks' => ['licenceCheckedOn' => $p->licence_checked_on?->toDateString(), 'contractSignedOn' => $p->contract_signed_on?->toDateString(),
                    'contractExpiresOn' => $p->contract_expires_on?->toDateString(),
                    'testPassedAt' => $p->test_passed_at?->toDateString(), 'missing' => $p->missingChecks(), 'statusNote' => $p->status_note],
            ]),
            'checksRequired' => (bool) config('launch.partner_checks'),
            // S22.3 The partner's own staff who use the partner portal.
            'portalUsers' => InvestmentPartner::with('users:id,name,email')->get()->mapWithKeys(fn (InvestmentPartner $p): array => [
                $p->id => $p->users->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values(),
            ]),
            'applications' => PartnerApplication::whereIn('status', ['submitted', 'in_review', 'awaiting_approval'])->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(array_keys(InvestmentPartner::ROLES))]]);
        $key = Str::slug($data['name'], '_');
        $base = $key;
        for ($i = 2; InvestmentPartner::where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }
        $partner = InvestmentPartner::create(['key' => $key, 'name' => $data['name'], 'driver' => 'manual', 'roles' => array_values(array_unique($data['roles'])), 'sort' => (int) InvestmentPartner::max('sort') + 1]);
        app(RecordAuditEvent::class)->handle('partner.added', $partner, [], ['name' => $partner->name, 'roles' => $partner->roles]);

        return back()->with('status', 'partner-added');
    }

    public function update(Request $request, InvestmentPartner $partner): RedirectResponse
    {
        Gate::authorize('admin');
        $fields = InvestmentPartner::FIELDS[$partner->driver] ?? [];
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(array_keys(InvestmentPartner::ROLES))],
            'enabled' => ['boolean'],
            'mode' => ['required', Rule::in(['sandbox', 'live'])],
            'fee_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'fee_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'fee_note' => ['nullable', 'string', 'max:300'],
            'regulator' => ['nullable', 'string', 'max:160'],
            'licence_number' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'payment_instructions' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
        foreach (array_keys($fields) as $name) {
            $rules['credentials.'.$name] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules);
        // S18.1 An API partner moves real money in live mode: only once its checks are done.
        if ($data['mode'] === 'live' && $partner->mode !== 'live' && ! $partner->readyForLive()) {
            return back()->withErrors(['mode' => 'Before live mode: '.implode('; ', $partner->missingChecks()).'.']);
        }

        $credentials = $partner->credentials ?? [];
        foreach ($fields as $name => [, $secret]) {
            $value = trim((string) ($data['credentials'][$name] ?? ''));
            // Masked secrets come back as "••••1234": keep the stored value unless a new one is typed.
            if ($value !== '' && ! str_starts_with($value, '••••')) {
                $credentials[$name] = $value;
            } elseif (! $secret) {
                $credentials[$name] = $value;
            }
        }
        $before = $partner->only(['enabled', 'mode', 'roles', 'fee_percent', 'fee_minimum']);
        unset($data['credentials']);
        $partner->fill([...$data, 'enabled' => $request->boolean('enabled'), 'roles' => array_values(array_unique($data['roles']))]);
        $partner->credentials = $credentials;
        if ($partner->enabled && ! $partner->isConfigured()) {
            return back()->withErrors(['partner' => 'Fill in every credential before switching '.$partner->name.' on.']);
        }
        if ($partner->enabled && $partner->driver === 'manual' && $partner->offers('escrow') && blank($partner->payment_instructions)) {
            return back()->withErrors(['partner' => 'Add the payment instructions investors follow before switching '.$partner->name.' on for escrow.']);
        }
        $partner->save();
        app(RecordAuditEvent::class)->handle('partner.updated', $partner, $before, [...$partner->only(['enabled', 'mode', 'roles', 'fee_percent', 'fee_minimum']), 'credentials_changed' => array_keys($credentials)]);

        return back()->with('status', 'partner-saved');
    }

    public function assign(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(InvestmentPartner::ROLES))],
            'partner_id' => ['nullable', 'integer', Rule::exists('investment_partners', 'id')],
        ]);
        $partner = isset($data['partner_id']) ? InvestmentPartner::findOrFail($data['partner_id']) : null;
        if ($partner !== null && (! $partner->enabled || ! $partner->offers($data['role']))) {
            return back()->withErrors(['assign' => $partner->name.' must be switched on and offer this role first.']);
        }
        // S18.1 In production a partner takes a role only after its checks.
        if ($partner !== null && config('launch.partner_checks') && ! $partner->readyForLive()) {
            return back()->withErrors(['assign' => $partner->name.' is not ready yet: '.implode('; ', $partner->missingChecks()).'.']);
        }
        $before = Partners::assignments()[$data['role']];
        Partners::assign($data['role'], $partner);
        app(RecordAuditEvent::class)->handle('partner.assigned', $partner, ['role' => $data['role'], 'partner_id' => $before], ['role' => $data['role'], 'partner_id' => $partner?->id]);

        return back()->with('status', 'partner-assigned');
    }

    /** S18.1 Staff record the checks: the licence on the regulator's register, the signed contract, a test transaction. */
    public function checks(Request $request, InvestmentPartner $partner): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'licence_number' => ['nullable', 'string', 'max:80'],
            'licence_checked_on' => ['nullable', 'date', 'before_or_equal:today'],
            'contract_signed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'contract_expires_on' => ['nullable', 'date', 'after:contract_signed_on'],
            'test_passed' => ['boolean'],
            'status_note' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! empty($data['licence_checked_on']) && blank($data['licence_number'] ?? $partner->licence_number)) {
            return back()->withErrors(['licence_number' => 'Add the licence number you checked.']);
        }
        if ($request->boolean('test_passed') && $partner->driver === 'tradesafe' && $partner->test_passed_at === null) {
            return back()->withErrors(['test_passed' => 'Use "Test the connection": it records the test when it passes.']);
        }
        $before = $partner->only(['licence_number', 'licence_checked_on', 'contract_signed_on', 'contract_expires_on', 'test_passed_at', 'status_note']);
        $partner->forceFill([
            'licence_number' => $data['licence_number'] ?? $partner->licence_number,
            'licence_checked_on' => $data['licence_checked_on'] ?? null, 'contract_signed_on' => $data['contract_signed_on'] ?? null,
            'contract_expires_on' => $data['contract_expires_on'] ?? null,
            'test_passed_at' => $partner->driver === 'tradesafe' ? $partner->test_passed_at : ($request->boolean('test_passed') ? ($partner->test_passed_at ?? now()) : null),
            'status_note' => $data['status_note'] ?? null, 'checks_by' => $request->user()?->getAuthIdentifier(),
        ])->save();
        app(RecordAuditEvent::class)->handle('partner.checks', $partner, $before, $partner->only(['licence_number', 'licence_checked_on', 'contract_signed_on', 'contract_expires_on', 'test_passed_at', 'status_note']));

        return back()->with('status', 'partner-checks-saved');
    }

    public function test(InvestmentPartner $partner): RedirectResponse
    {
        Gate::authorize('admin');
        if ($partner->driver !== 'tradesafe') {
            return back()->with('status', $partner->name.' is run manually from its own portal; there is no connection to test.');
        }
        try {
            $message = (new TradeSafeClient($partner))->test();
        } catch (Throwable $e) {
            return back()->withErrors(['partner' => $e->getMessage()]);
        }
        app(RecordAuditEvent::class)->handle('partner.tested', $partner, [], ['mode' => $partner->mode]);
        // S18.1 A passing test counts towards going live.
        $partner->forceFill(['test_passed_at' => now()])->save();

        return back()->with('status', $message);
    }
}
