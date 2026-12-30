<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\Escrow\FakePayoutEscrow;
use App\Modules\Ecosystem\Rewards\Escrow\PayoutEscrows;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutLine;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S23.2 The sponsor portal: a sponsor organisation (for example a government department) sees the chapters and the
 * ambassadors it funds, by name for those who agreed, their results, the impact on the people they brought in (totals
 * only, groups under 5 hidden) and the monthly runs. Its administrators set the rate, the cap and auto-approval.
 * Never shown: contact details, bank details or anyone's own demographic answers.
 */
class SponsorController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $mine = Sponsors::for($user);
        $sponsor = $request->filled('o')
            ? Organisation::where('slug', (string) $request->query('o'))->firstOrFail()
            : $mine->first();
        abort_if($sponsor === null, 403, 'The sponsor portal is for the staff of organisations that fund ambassadors.');
        abort_unless($mine->contains('id', $sponsor->id) || $user->can('staff'), 403);
        $isAdmin = $sponsor->isAdmin($user) || $user->can('admin');

        $now = now('Africa/Johannesburg');
        [$start, $end] = [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()];
        $settings = ChapterReward::with('chapter:id,slug,name')->where('sponsor_organisation_id', $sponsor->id)->get();
        $referred = collect();
        $estimate = 0;
        $chapters = $settings->map(function (ChapterReward $s) use ($sponsor, $start, $end, &$referred, &$estimate): array {
            $chapter = $s->chapter;
            $since = Carbon::create(2000);
            $ambassadors = ReferralCode::with('user:id,name')->where('organisation_id', $chapter->id)->get()->map(function (ReferralCode $code) use ($s, $sponsor, $chapter, $start, $end, $since, &$referred, &$estimate): array {
                $agreed = PayoutDetail::where('user_id', $code->user_id)->whereNotNull('share_with_sponsor_at')->exists();
                $month = AmbassadorRewards::monthPoints($chapter, $code->user_id, $start, $end);
                [$amount] = AmbassadorRewards::amount($month['points'], $s);
                $estimate += $s->enabled ? $amount : 0;
                $toDate = AmbassadorRewards::monthPoints($chapter, $code->user_id, $since, now());
                if ($agreed) {
                    $referred = $referred->merge(User::where('referred_by', $code->user_id)->where('referred_organisation_id', $chapter->id)->whereNull('referral_flag')->pluck('id'));
                }

                return [
                    // Names only for ambassadors who agreed to share them with the sponsor (decision 3).
                    'name' => $agreed ? $code->user->name : null, 'agreed' => $agreed,
                    'month' => $month + ['amount' => $s->enabled ? $amount : 0], 'toDate' => $toDate,
                    'paid' => $agreed ? (int) PayoutLine::where('user_id', $code->user_id)->whereIn('status', ['sent', 'paid'])
                        ->whereHas('run', fn ($q) => $q->where('sponsor_organisation_id', $sponsor->id)->where('organisation_id', $chapter->id))->sum('amount') : null,
                ];
            })->sortByDesc(fn (array $a): int => $a['month']['points'])->values();

            return [
                'slug' => $chapter->slug, 'name' => $chapter->name, 'enabled' => $s->enabled, 'randPerPoint' => $s->cents_per_point / 100, 'cap' => $s->monthly_cap,
                'ambassadors' => $ambassadors,
                'totals' => ['signups' => $ambassadors->sum('toDate.signups'), 'courses' => $ambassadors->sum('toDate.courses'), 'events' => $ambassadors->sum('toDate.events')],
            ];
        })->values();

        $profile = Sponsors::profile($sponsor);
        $runs = PayoutRun::with('organisation:id,name')->where('sponsor_organisation_id', $sponsor->id)->latest('month')->latest('id')->limit(36)->get();
        $lastMonth = $now->copy()->subMonthNoOverflow()->format('Y-m');

        return Inertia::render('sponsor/portal', [
            'sponsor' => ['slug' => $sponsor->slug, 'name' => $sponsor->name, 'isAdmin' => $isAdmin],
            'others' => $mine->where('id', '!=', $sponsor->id)->map(fn (Organisation $o): array => ['slug' => $o->slug, 'name' => $o->name])->values(),
            'profile' => ['auto_approve' => $profile->auto_approve, 'finance_email' => $profile->finance_email ?? '', 'monthly_budget' => $profile->monthly_budget],
            'budget' => ['budget' => $profile->monthly_budget, 'estimate' => $estimate, 'lastMonth' => (int) $runs->where('month', $lastMonth)->sum('total'), 'month' => $now->format('F Y')],
            'chapters' => $chapters,
            'challenges' => self::challenges($sponsor),
            'impact' => DemographicsReport::forUserIds($referred->unique()->values(), 'People the ambassadors brought in'),
            'runs' => $runs->map(fn (PayoutRun $r): array => ['id' => $r->id, 'chapter' => $r->organisation->name, 'month' => $r->label(), 'status' => $r->status,
                'total' => $r->total, 'lines' => $r->lines()->where('status', '!=', 'held')->count(), 'reference' => $r->escrow_reference, 'checkoutUrl' => $r->checkout_url,
                'funding' => $r->funding, 'declinedReason' => $r->declined_reason,
                'approval' => $r->sponsor_approved_at === null ? null : ($r->auto_approved ? 'Approved automatically' : 'Approved by '.User::find($r->sponsor_approved_by)?->name).' on '.$r->sponsor_approved_at->format('j M Y'),
                'payees' => in_array($r->status, ['awaiting_sponsor'], true) ? $r->lines()->with('user:id,name')->where('status', 'pending')->get()
                    ->map(fn (PayoutLine $l): array => ['name' => $l->user->name, 'points' => $l->points, 'amount' => $l->amount])->values() : [],
            ])->values(),
            'statuses' => PayoutRun::STATUSES,
            'escrow' => PayoutEscrows::driver()?->name(),
            'testPayments' => ! app()->isProduction() && PayoutEscrows::driver() instanceof FakePayoutEscrow,
        ]);
    }

    public function profile(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->sponsorAdmin($request, $organisation);
        $data = $request->validate([
            'auto_approve' => ['required', 'boolean'], 'finance_email' => ['nullable', 'email', 'max:160'],
            'monthly_budget' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);
        $profile = Sponsors::profile($organisation);
        $before = $profile->only(['auto_approve', 'finance_email', 'monthly_budget']);
        $profile->fill($data + ['updated_by' => $user->id])->save();
        app(RecordAuditEvent::class)->handle('sponsor.profile_updated', $organisation, $before, $profile->only(['auto_approve', 'finance_email', 'monthly_budget']));

        return back()->with('status', 'Sponsor profile saved.');
    }

    /** The sponsor funds the chapter: switch, rand per point and the monthly cap per ambassador. */
    public function chapter(Request $request, Organisation $organisation, Organisation $chapter): RedirectResponse
    {
        $user = $this->sponsorAdmin($request, $organisation);
        $settings = ChapterReward::where('organisation_id', $chapter->id)->where('sponsor_organisation_id', $organisation->id)->firstOrFail();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'rand_per_point' => ['required', 'numeric', 'min:0', 'max:100'], 'monthly_cap' => ['required', 'integer', 'min:0', 'max:20000'],
        ]);
        $before = $settings->only(['enabled', 'cents_per_point', 'monthly_cap']);
        $settings->fill(['enabled' => (bool) $data['enabled'], 'cents_per_point' => (int) round(((float) $data['rand_per_point']) * 100),
            'monthly_cap' => (int) $data['monthly_cap'], 'updated_by' => $user->id])->save();
        app(RecordAuditEvent::class)->handle('sponsor.chapter_updated', $chapter, $before, $settings->only(['enabled', 'cents_per_point', 'monthly_cap']));

        return back()->with('status', 'Funding for '.$chapter->name.' saved.');
    }

    /** S23.3 The sponsor's key: an administrator of the sponsor organisation approves the run (never platform staff). */
    public function approve(Request $request, PayoutRun $run): RedirectResponse
    {
        $user = $this->runAdmin($request, $run);
        AmbassadorRewards::sponsorApprove($run, $user);
        $run->refresh();

        return back()->with('status', $run->status === 'awaiting_funds'
            ? 'Approved. Pay R'.$run->total.' into escrow with reference '.$run->escrow_reference.'.'
            : 'Approved. The ambassadors are being paid.');
    }

    public function decline(Request $request, PayoutRun $run): RedirectResponse
    {
        $user = $this->runAdmin($request, $run);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Say why, so our team can fix the run.']);
        AmbassadorRewards::decline($run, $user, $data['reason']);

        return back()->with('status', 'Declined. Our team has been told why.');
    }

    public function checkPayment(Request $request, PayoutRun $run): RedirectResponse
    {
        $this->runMember($request, $run);
        $status = AmbassadorRewards::refreshPayment($run);

        return back()->with('status', $status === 'funded' ? 'Payment received by the escrow partner. Our team releases it to the ambassadors.' : 'The escrow partner has not received the payment yet.');
    }

    /** Outside production, with the test escrow only: pretend the sponsor paid, so the whole flow can be tried. */
    public function testPayment(Request $request, PayoutRun $run): RedirectResponse
    {
        abort_if(app()->isProduction() || ! PayoutEscrows::driver() instanceof FakePayoutEscrow, 404);
        $this->runAdmin($request, $run);
        abort_unless($run->status === 'awaiting_funds', 409);
        $run->update(['escrow_state' => 'FUNDS_RECEIVED']);
        AmbassadorRewards::refreshPayment($run);

        return back()->with('status', 'Test payment recorded (no money moved). Our team releases it to the ambassadors.');
    }

    private function runAdmin(Request $request, PayoutRun $run): User
    {
        $user = $this->user($request);
        abort_unless($run->sponsor !== null && $run->sponsor->isAdmin($user), 403);

        return $user;
    }

    private function runMember(Request $request, PayoutRun $run): User
    {
        $user = $this->user($request);
        abort_unless(($run->sponsor !== null && Sponsors::for($user)->contains('id', $run->sponsor->id)) || $user->can('staff'), 403);

        return $user;
    }

    private function sponsorAdmin(Request $request, Organisation $organisation): User
    {
        $user = $this->user($request);
        abort_unless(($organisation->isAdmin($user) && Sponsors::isSponsor($organisation)) || $user->can('admin'), 403);

        return $user;
    }

    /**
     * S61 Challenges this sponsor funds: reach and results as totals. Entrants who came through a campus chapter are
     * counted per chapter, and a chapter with fewer than 5 is shown as "under 5". Winners are named only once announced.
     *
     * @return list<array<string, mixed>>
     */
    private static function challenges(Organisation $sponsor): array
    {
        return Challenge::with('organisation:id,name')->where('sponsor_organisation_id', $sponsor->id)->latest('closes_at')->get()->map(function (Challenge $c): array {
            $subs = ChallengeSubmission::with(['user:id,referred_organisation_id', 'team.members:users.id,users.referred_organisation_id'])->where('challenge_id', $c->id)->whereNotNull('submitted_at')->get();
            $people = $subs->flatMap(fn (ChallengeSubmission $s) => collect([$s->user])->merge($s->team->members ?? []))->filter()->unique('id');
            $chapterNames = Organisation::whereIn('id', $people->pluck('referred_organisation_id')->filter()->unique())->where('type', OrganisationType::CampusChapter)->pluck('name', 'id');
            $byChapter = $people->filter(fn ($u) => $chapterNames->has($u->referred_organisation_id))->groupBy('referred_organisation_id')
                ->map(fn ($g, $id): array => ['chapter' => $chapterNames[$id], 'people' => $g->count() < 5 ? 'under 5' : (string) $g->count()])->values();

            return [
                'slug' => $c->slug, 'title' => $c->title, 'host' => $c->organisation->name, 'phase' => $c->phase(), 'closes' => $c->closes_at->format('j M Y'),
                'prize' => $c->prize_description, 'prizeValue' => $c->prize_value, 'entries' => $subs->count(), 'people' => $people->count(),
                'viaCampus' => $people->filter(fn ($u) => $chapterNames->has($u->referred_organisation_id))->count(), 'byChapter' => $byChapter,
                'shortlisted' => $subs->whereIn('status', ['shortlisted', 'winner'])->count(),
                'winners' => $c->winners_announced_at === null ? [] : $subs->where('status', 'winner')->map(fn (ChallengeSubmission $s): string => $s->team->name ?? $s->title)->values()->all(),
            ];
        })->values()->all();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
