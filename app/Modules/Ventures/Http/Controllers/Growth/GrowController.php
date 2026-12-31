<?php

namespace App\Modules\Ventures\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Support\Industries;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Growth\VentureGrowth;
use App\Modules\Ventures\Models\IncubationApplication;
use App\Modules\Ventures\Models\IncubationIntake;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReferral;
use App\Modules\Ventures\Models\VentureTraction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S60 Minutes of 30 Dec, point 9: the venture's "Grow" tab after registration: pitching, market access, incubation,
 * commercialisation and referral support, each with what is done and what to do next.
 */
class GrowController extends Controller
{
    public function show(Request $request, Venture $venture): Response
    {
        Gate::authorize('update', $venture);
        $approved = VentureGrowth::approved($venture);
        $applied = IncubationApplication::where('venture_id', $venture->id)->get()->keyBy('incubation_intake_id');

        return Inertia::render('ventures/grow', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'status' => $venture->status->value, 'sector' => $venture->sector],
            'approved' => $approved,
            'documentsVerified' => VentureGrowth::documentsVerified($venture),
            'stages' => array_values(VentureGrowth::stages($venture)),
            'intakes' => IncubationIntake::with('organisation:id,name,slug')->where('status', 'open')
                ->where(fn ($q) => $q->whereNull('closes_on')->orWhere('closes_on', '>=', today()))->latest()->limit(20)->get()
                ->map(fn (IncubationIntake $i): array => [
                    'id' => $i->id, 'title' => $i->title, 'description' => $i->description, 'organisation' => $i->organisation->name,
                    'closes' => $i->closes_on?->format('j M Y'), 'seats' => $i->seats,
                    'sectors' => collect($i->sectors ?? [])->map(fn (string $s): string => Industries::label($s) ?? $s)->values(),
                    'fits' => $i->sectors === null || $i->sectors === [] || in_array($venture->sector, $i->sectors, true),
                    'application' => ($a = $applied->get($i->id)) === null ? null : ['id' => $a->id, 'status' => $a->status, 'label' => IncubationApplication::STATUSES[$a->status] ?? $a->status, 'note' => $a->decision_note],
                ])->sortByDesc('fits')->values(),
            'traction' => VentureTraction::where('venture_id', $venture->id)->orderByDesc('month')->limit(12)->get()->sortBy('month')->values()
                ->map(fn (VentureTraction $t): array => ['month' => $t->month->format('Y-m'), 'label' => $t->month->format('M Y'), 'customers' => $t->customers, 'revenue' => $t->revenue, 'jobs' => $t->jobs]),
            'referrals' => VentureReferral::where('venture_id', $venture->id)->latest()->get()->map(fn (VentureReferral $r): array => [
                'id' => $r->id, 'kind' => VentureReferral::KINDS[$r->kind] ?? $r->kind, 'need' => $r->need, 'status' => $r->status, 'statusLabel' => VentureReferral::STATUSES[$r->status] ?? $r->status,
                'partner' => $r->partner_name, 'contact' => $r->partner_contact, 'hqNote' => $r->hq_note, 'outcome' => $r->outcome, 'asked' => $r->created_at->format('j M Y'),
            ]),
            'referralKinds' => VentureReferral::KINDS,
            'teamSlug' => $venture->team?->slug,
        ]);
    }

    /** Apply to an incubator's intake with the venture passport and a short motivation. */
    public function apply(Request $request, Venture $venture, IncubationIntake $intake): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless(VentureGrowth::approved($venture), 403, 'Incubation opens once HQ has approved the venture.');
        abort_unless($intake->isOpen(), 409, 'This intake is closed.');
        $data = $request->validate(['motivation' => ['required', 'string', 'min:30', 'max:1500']],
            ['motivation.min' => 'Say in a few sentences why this programme and what you want from it (at least 30 characters).']);
        $user = $this->user($request);
        $exists = IncubationApplication::where('incubation_intake_id', $intake->id)->where('venture_id', $venture->id)->first();
        abort_if($exists !== null && $exists->status !== 'withdrawn', 409, 'You already applied to this intake.');
        IncubationApplication::updateOrCreate(['incubation_intake_id' => $intake->id, 'venture_id' => $venture->id],
            ['applied_by' => $user->id, 'motivation' => $data['motivation'], 'status' => 'applied', 'decision_note' => null, 'decided_by' => null, 'decided_at' => null]);
        foreach ($intake->organisation->members()->wherePivot('role', 'admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Ventures, $venture->name.' applied to "'.$intake->title.'"', 'Read the application and the venture passport, then accept or decline.',
                '/organisations/'.$intake->organisation->slug.'/incubation', 'Open applications', urgent: true);
        }

        return back()->with('status', 'Applied to '.$intake->organisation->name.'. They were told and will reply here.');
    }

    public function withdraw(Request $request, Venture $venture, IncubationApplication $application): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($application->venture_id === $venture->id && $application->status === 'applied', 409);
        $application->update(['status' => 'withdrawn']);

        return back()->with('status', 'Application withdrawn.');
    }

    /** Commercialisation: one month of customers, sales and jobs (self-reported; the latest report for a month counts). */
    public function traction(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless(VentureGrowth::approved($venture), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m'), 'after_or_equal:'.now()->subYears(2)->format('Y-m')],
            'customers' => ['required', 'integer', 'min:0', 'max:10000000'], 'revenue' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'jobs' => ['required', 'integer', 'min:0', 'max:100000'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['month.before_or_equal' => 'The month cannot be in the future.', 'month.after_or_equal' => 'Report months from the last two years.']);
        $month = Carbon::createFromFormat('!Y-m', $data['month'])->startOfMonth();
        $row = VentureTraction::where('venture_id', $venture->id)->whereDate('month', $month->toDateString())->first() ?? new VentureTraction(['venture_id' => $venture->id, 'month' => $month]);
        $row->fill(['customers' => $data['customers'], 'revenue' => $data['revenue'], 'jobs' => $data['jobs'], 'note' => $data['note'] ?? null, 'reported_by' => $this->user($request)->id])->save();

        return back()->with('status', 'Saved '.Carbon::createFromFormat('!Y-m', $data['month'])->format('F Y').'. It counts towards your Commercialisation stage.');
    }

    /** Referral support: the venture says what it needs; HQ refers it to a partner. */
    public function refer(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless(VentureGrowth::approved($venture), 403);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(VentureReferral::KINDS))], 'need' => ['required', 'string', 'min:20', 'max:1000']],
            ['need.min' => 'Say what help you need, in a sentence or two (at least 20 characters).']);
        $referral = VentureReferral::create(['venture_id' => $venture->id, 'kind' => $data['kind'], 'need' => $data['need'], 'status' => 'requested', 'requested_by' => $this->user($request)->id]);
        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Ventures, 'Referral asked: '.$venture->name, (VentureReferral::KINDS[$data['kind']] ?? $data['kind']).'. '.$data['need'],
                '/admin/venture-referrals', 'Refer them');
        }
        app(RecordAuditEvent::class)->handle('venture.referral_requested', $referral, [], ['kind' => $data['kind']]);

        return back()->with('status', 'Sent to HQ. They will refer you to a partner and tell you here.');
    }

    /** The venture says whether the partner helped. */
    public function outcome(Request $request, Venture $venture, VentureReferral $referral): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($referral->venture_id === $venture->id && $referral->status === 'referred', 409);
        $data = $request->validate(['helped' => ['required', 'boolean'], 'outcome' => ['nullable', 'string', 'max:500']]);
        $referral->update(['status' => $data['helped'] ? 'helped' : 'closed', 'outcome' => $data['outcome'] ?? null, 'closed_at' => now()]);

        return back()->with('status', $data['helped'] ? 'Thanks. Marked as helped.' : 'Thanks. HQ will see it did not help, and can try another partner.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
