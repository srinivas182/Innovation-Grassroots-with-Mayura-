<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Pricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Prices on the public site. Since Sprint 5 they live in the billing plans (one source for the
 * landing page and checkout), so this page forwards to Billing → Plans. The update keeps working
 * for the four headline prices and the note.
 */
class SettingsController extends Controller
{
    /** Plan for each headline price on the public site. */
    public const PLANS = [
        'investor_monthly' => 'investor_monthly', 'investor_yearly' => 'investor_yearly',
        'organisation_yearly' => 'organisation_starter', 'organisation_growth_yearly' => 'organisation_growth',
    ];

    public function edit(): RedirectResponse
    {
        Gate::authorize('admin');

        return redirect('/admin/billing?tab=plans');
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'investor_monthly' => ['required', 'integer', 'min:0', 'max:1000000'],
            'investor_yearly' => ['required', 'integer', 'min:0', 'max:10000000'],
            'organisation_yearly' => ['required', 'integer', 'min:0', 'max:100000000'],
            'organisation_growth_yearly' => ['required', 'integer', 'min:0', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $before = Pricing::all();
        foreach (self::PLANS as $field => $key) {
            Plan::where('key', $key)->first()?->update(['price_cents' => (int) $data[$field] * 100]);
        }
        SiteSettings::set('pricing', ['note' => $data['note'] ?? null]);
        app(RecordAuditEvent::class)->handle('settings.pricing_changed', null, $before, Pricing::all());

        return back()->with('status', 'settings-saved');
    }
}
