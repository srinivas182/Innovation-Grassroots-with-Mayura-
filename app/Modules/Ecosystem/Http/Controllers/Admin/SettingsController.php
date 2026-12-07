<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Site settings: prices shown on the public site. Administrators only. */
class SettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('admin');

        return Inertia::render('admin/settings', ['pricing' => SiteSettings::get('pricing'), 'defaults' => SiteSettings::DEFAULTS['pricing']]);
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

        $before = SiteSettings::get('pricing');
        SiteSettings::set('pricing', $data);
        app(RecordAuditEvent::class)->handle('settings.pricing_changed', null, $before, $data);

        return back()->with('status', 'settings-saved');
    }
}
