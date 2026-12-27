<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Support\FundingReport;
use App\Modules\Mentorship\Support\Funds;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S44–S45 Funds that back mentors: the funder sets one up, invites mentors, and sees who spent how much, on which team
 * and for what. Mentors accept or decline, and see which fund their spending counts against.
 */
class FundController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $adminOf = Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->orderBy('name')->get(['id', 'name']);

        return Inertia::render('funds/index', [
            'funds' => Funds::visibleTo($user)->map(fn (MentorFund $f): array => $this->row($f))->values(),
            'memberships' => MentorFundMentor::with('fund.organisation', 'fund.owner')->where('mentor_id', $user->id)->whereIn('status', ['invited', 'active'])->get()
                ->map(fn (MentorFundMentor $m): array => ['id' => $m->id, 'status' => $m->status, 'fund' => $m->fund->name, 'funder' => $m->fund->funderName(),
                    'purpose' => $m->fund->purpose])->values(),
            'organisations' => $adminOf,
            'isMentor' => $user->hasRole('mentor'),
            'legal' => Funds::LEGAL_NOTE,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'funder_kind' => ['required', Rule::in(['organisation', 'individual'])],
            'organisation_id' => ['required_if:funder_kind,organisation', 'nullable', 'integer'],
            'department' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'purpose' => ['required', 'string', 'max:500'],
            'pledged' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ], ['organisation_id.required_if' => 'Choose the organisation that funds this.']);
        if ($data['funder_kind'] === 'organisation') {
            $org = Organisation::findOrFail($data['organisation_id']);
            abort_unless($org->isAdmin($user), 403);
        } else {
            $data['organisation_id'] = null;
            $data['department'] = null;
        }
        $fund = MentorFund::create($data + ['owner_id' => $user->id, 'status' => 'active']);

        return to_route('mentorship.funds.show', $fund);
    }

    public function show(Request $request, MentorFund $fund): Response
    {
        $user = $this->user($request);
        abort_unless(Funds::canView($user, $fund), 403);
        $fund->load('organisation', 'owner');

        return Inertia::render('funds/show', [
            'fund' => $this->row($fund) + ['purpose' => $fund->purpose, 'department' => $fund->department],
            'report' => Funds::report($fund),
            // S48 Money by month and quarter, supplier payments, and the full history as CSV.
            'periods' => FundingReport::periods(MentorInvestment::where('mentor_fund_id', $fund->id)->get()),
            'suppliers' => FundingReport::suppliers(MoneyRequest::where('mentor_fund_id', $fund->id)),
            // Story 27 Dec: the stake each team agreed with this fund's mentors, held in the funder's name.
            'stakes' => FundingReport::stakes(Mentorship::with('team:id,name', 'mentor:id,name')->where('status', 'active')
                ->whereIn('mentor_id', $fund->mentors()->where('status', 'active')->pluck('mentor_id'))->orderByDesc('started_at')->get()),
            'mentors' => $fund->mentors()->with('mentor:id,name')->orderByRaw("case status when 'active' then 0 when 'invited' then 1 else 2 end")->get()
                ->map(fn (MentorFundMentor $m): array => ['id' => $m->id, 'name' => $m->mentor->name, 'status' => $m->status, 'since' => $m->joined_at?->format('j M Y'),
                    'contribution' => '/mentors/'.$m->mentor_id.'/contribution'])->values(),
            'canManage' => Funds::canManage($user, $fund),
            'legal' => Funds::LEGAL_NOTE,
            'stakeRule' => $fund->funder_kind === 'organisation'
                ? 'Any stake these mentors earn under agreed terms is held by '.$fund->funderName().', not by the mentors.'
                : 'Any stake these mentors earn under agreed terms is held by '.$fund->funderName().', not by the mentors working under you.',
        ]);
    }

    public function csv(Request $request, MentorFund $fund): \Illuminate\Http\Response
    {
        abort_unless(Funds::canView($this->user($request), $fund), 403);

        return response(FundingReport::csv(MentorInvestment::where('mentor_fund_id', $fund->id)->orderBy('spent_on')->get()), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="fund-'.Str::slug($fund->name).'-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    public function invite(Request $request, MentorFund $fund): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(Funds::canManage($user, $fund) && $fund->status === 'active', 403);
        $data = $request->validate(['email' => ['required', 'email']]);
        $mentor = User::where('email', $data['email'])->first();
        if ($mentor === null || ! $mentor->hasRole('mentor')) {
            return back()->withErrors(['email' => 'No mentor on the platform uses that email. Ask them to sign up as a mentor first.']);
        }
        $row = MentorFundMentor::firstOrNew(['mentor_fund_id' => $fund->id, 'mentor_id' => $mentor->id]);
        if ($row->exists && in_array($row->status, ['invited', 'active'], true)) {
            return back()->withErrors(['email' => $mentor->name.' is already '.($row->status === 'active' ? 'in this fund' : 'invited').'.']);
        }
        $row->fill(['status' => 'invited', 'invited_by' => $user->id, 'joined_at' => null])->save();
        app(Notifier::class)->send($mentor, Category::Mentoring, $fund->funderName().' invites you to “'.$fund->name.'”',
            'Your spending on teams would count against this fund, and any stake you earn would be held by '.$fund->funderName().'.', '/funds', 'Decide', true);

        return back()->with('status', 'mentor-invited');
    }

    /** The mentor accepts (leaving any other fund, so a stake's holder is always clear), declines, or leaves. */
    public function respond(Request $request, MentorFundMentor $membership): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($membership->mentor_id === $user->id, 403);
        $decision = $request->validate(['decision' => ['required', Rule::in(['accept', 'decline', 'leave'])]])['decision'];
        if ($decision === 'accept') {
            abort_unless($membership->status === 'invited' && $membership->fund->status === 'active', 409);
            MentorFundMentor::where('mentor_id', $user->id)->where('status', 'active')->update(['status' => 'left']);
            $membership->update(['status' => 'active', 'joined_at' => now()]);
        } else {
            $membership->update(['status' => $decision === 'decline' ? 'declined' : 'left']);
        }
        app(Notifier::class)->send($membership->fund->owner, Category::Mentoring,
            $user->name.' '.match ($decision) {
                'accept' => 'joined', 'decline' => 'declined', default => 'left'
            }.' “'.$membership->fund->name.'”', null, '/funds/'.$membership->mentor_fund_id, 'Open');

        return back();
    }

    public function close(Request $request, MentorFund $fund): RedirectResponse
    {
        abort_unless(Funds::canManage($this->user($request), $fund), 403);
        $fund->update(['status' => 'closed']);

        return back();
    }

    /** @return array<string, mixed> */
    private function row(MentorFund $f): array
    {
        return ['id' => $f->id, 'name' => $f->name, 'funder' => $f->funderName(), 'kind' => $f->funder_kind, 'status' => $f->status, 'pledged' => $f->pledged,
            'spent' => (int) $f->spends()->sum('amount'), 'mentors' => $f->mentors()->where('status', 'active')->count()];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
