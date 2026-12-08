<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Investing\Models\ExchangeRate;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Support\Fx;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S9-C2 The diaspora investor track: residence and currency, exchange-control guidance, showcases and rates. */
class DiasporaController extends Controller
{
    /** Countries South Africans abroad most often live in; anyone else chooses "Other". */
    public const COUNTRIES = [
        'GB' => 'United Kingdom', 'US' => 'United States', 'AU' => 'Australia', 'NZ' => 'New Zealand', 'CA' => 'Canada', 'IE' => 'Ireland',
        'AE' => 'United Arab Emirates', 'QA' => 'Qatar', 'NL' => 'Netherlands', 'DE' => 'Germany', 'PT' => 'Portugal', 'MU' => 'Mauritius',
        'BW' => 'Botswana', 'NA' => 'Namibia', 'ZZ' => 'Other',
    ];

    public function residency(Request $request): Response
    {
        $profile = $this->profile($request);

        return Inertia::render('investing/residency', [
            'profile' => ['residency' => $profile->residency ?? 'resident', 'country' => $profile->country ?? '', 'taxResidence' => $profile->tax_residence ?? '',
                'currency' => $profile->currency, 'acknowledged' => $profile->exchange_control_ack_at !== null],
            'countries' => self::COUNTRIES,
            'currencies' => ['ZAR' => 'South African rand only'] + array_map(fn (array $c): string => $c[0], Fx::CURRENCIES),
        ]);
    }

    public function saveResidency(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate([
            'residency' => ['required', Rule::in(['resident', 'non_resident'])],
            'country' => ['required_if:residency,non_resident', 'nullable', Rule::in(array_keys(self::COUNTRIES))],
            'tax_residence' => ['nullable', 'string', 'max:80'],
            'currency' => ['required', Rule::in(array_merge(['ZAR'], array_keys(Fx::CURRENCIES)))],
            'acknowledge' => ['required_if:residency,non_resident', 'boolean'],
        ], ['acknowledge.required_if' => 'Confirm that you have read the exchange-control guidance.']);
        if ($data['residency'] === 'non_resident' && ! ($data['acknowledge'] ?? false)) {
            return back()->withErrors(['acknowledge' => 'Confirm that you have read the exchange-control guidance.']);
        }
        $profile->update([
            'residency' => $data['residency'], 'country' => $data['residency'] === 'non_resident' ? $data['country'] : null,
            'tax_residence' => $data['tax_residence'] ?? null, 'currency' => $data['currency'],
            'exchange_control_ack_at' => $data['residency'] === 'non_resident' ? ($profile->exchange_control_ack_at ?? now()) : null,
        ]);

        return back()->with('status', 'residency-saved');
    }

    public function guidance(): Response
    {
        return Inertia::render('public/exchange-control')->withViewData(['meta' => Seo::page('Investing from abroad: exchange-control guidance',
            'How South Africans abroad and other non-residents can invest in South African ventures on Grassroots Enterprise: banks, share certificates, tax and bringing money home.')]);
    }

    /** Public: the ventures chosen for diaspora investors. Names and what they do; amounts only for signed-in investors. */
    public function showcase(): Response
    {
        $ventures = PitchFeed::listed()->whereHas('pitch', fn ($q) => $q->whereNotNull('diaspora_showcase_at'))->orderBy('name')->get();

        return Inertia::render('public/diaspora', [
            'ventures' => $ventures->map(fn (Venture $v): array => ['name' => $v->name, 'slug' => $v->slug, 'tagline' => $v->tagline,
                'sector' => $v->sector === null ? null : Str::headline($v->sector), 'province' => $v->province === null ? null : Str::headline($v->province)])->values(),
            'currencies' => array_keys(Fx::CURRENCIES),
        ])->withViewData(['meta' => Seo::page('Invest in South African ventures from abroad',
            'Mentor-approved, checked South African ventures chosen for investors abroad, with amounts in your currency beside the rand.', [Seo::organization()])]);
    }

    public function admin(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/diaspora', [
            'rates' => collect(Fx::CURRENCIES)->map(function (array $c, string $code): array {
                $latest = ExchangeRate::where('currency', $code)->latest('id')->first();

                return ['currency' => $code, 'name' => $c[0], 'zarPerUnit' => $latest === null ? null : (float) $latest->zar_per_unit,
                    'asOf' => $latest?->as_of->toFormattedDateString(), 'manual' => $latest->manual ?? false, 'source' => $latest?->source];
            })->values(),
            'ventures' => PitchFeed::listed()->with('pitch')->orderBy('name')->get()->map(fn (Venture $v): array => [
                'id' => $v->id, 'name' => $v->name, 'showcase' => $v->pitch?->diaspora_showcase_at !== null,
            ])->values(),
            'nonResidents' => InvestorProfile::where('residency', 'non_resident')->count(),
        ]);
    }

    /** An administrator sets a rate by hand; the daily feed leaves it alone until it is switched back to automatic. */
    public function setRate(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['currency' => ['required', Rule::in(array_keys(Fx::CURRENCIES))], 'zar_per_unit' => ['required', 'numeric', 'min:0.0001', 'max:1000']]);
        /** @var User $user */
        $user = $request->user();
        ExchangeRate::create($data + ['source' => 'manual', 'manual' => true, 'as_of' => now()->toDateString(), 'set_by' => $user->id]);
        Fx::forget();
        app(RecordAuditEvent::class)->handle('fx.rate_set', null, [], $data);

        return back()->with('status', 'rate-saved');
    }

    public function automatic(string $currency): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless(isset(Fx::CURRENCIES[$currency]), 404);
        ExchangeRate::where('currency', $currency)->where('manual', true)->update(['manual' => false]);
        Fx::forget();

        return back()->with('status', 'rate-automatic');
    }

    public function toggleShowcase(Venture $venture): RedirectResponse
    {
        Gate::authorize('staff');
        $pitch = Pitch::where('venture_id', $venture->id)->firstOrFail();
        abort_unless(PitchFeed::listed()->whereKey($venture->id)->exists(), 422);
        $pitch->update(['diaspora_showcase_at' => $pitch->diaspora_showcase_at === null ? now() : null]);

        return back();
    }

    private function profile(Request $request): InvestorProfile
    {
        /** @var User $user */
        $user = $request->user();
        $profile = InvestorAccess::profile($user);
        abort_if($profile === null, 403);

        return $profile;
    }
}
