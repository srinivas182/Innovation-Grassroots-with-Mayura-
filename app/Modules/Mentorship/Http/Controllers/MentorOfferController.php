<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\Funds;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S19.2 Mentor Offer cards, the investment ledger per team, side-by-side comparison, staff checks of
 * receipts, and the fair-terms rules in admin settings.
 */
class MentorOfferController extends Controller
{
    public const MAX_COMPARE = 3;

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('mentor'), 403);
        $offer = MentorOffer::where('mentor_id', $user->id)->first();

        return Inertia::render('mentorship/offer', [
            'offer' => $offer === null ? null : [...$offer->only(['kind', 'hours_per_month', 'cash_min', 'cash_max', 'ask', 'revenue_share_cap', 'vesting_months', 'notes', 'support_months']),
                'services' => $offer->services ?? [], 'equity_percent' => $offer->equity_percent !== null ? (float) $offer->equity_percent : null,
                'revenue_share_percent' => $offer->revenue_share_percent !== null ? (float) $offer->revenue_share_percent : null, 'published' => $offer->published_at !== null],
            'preview' => MentorOffers::card($user->id),
            'rules' => MentorOffers::rules(),
            'kinds' => MentorOffer::KINDS, 'services' => MentorOffer::SERVICES, 'asks' => MentorOffer::ASKS,
            'teams' => Mentorship::with('team:id,name,slug')->where('mentor_id', $user->id)->get()->map(fn (Mentorship $m): array => [
                'name' => $m->team->name, 'slug' => $m->team->slug, 'active' => $m->status === 'active',
                'invested' => (int) MentorInvestment::where('mentor_id', $user->id)->where('team_id', $m->team_id)->sum('amount'),
            ])->unique('slug')->values(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('mentor'), 403);
        $rules = MentorOffers::rules();
        $validator = validator($request->all(), [
            'kind' => ['required', Rule::in(array_keys(MentorOffer::KINDS))],
            'hours_per_month' => ['required', 'integer', 'between:1,160'],
            'cash_min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'cash_max' => ['nullable', 'integer', 'min:0', 'max:100000000', 'gte:cash_min'],
            'services' => ['array'], 'services.*' => [Rule::in(array_keys(MentorOffer::SERVICES))],
            'ask' => ['required', Rule::in(array_keys(MentorOffer::ASKS))],
            'equity_percent' => ['required_if:ask,equity', 'nullable', 'numeric', 'gt:0', 'max:'.$rules['equity_cap']],
            'vesting_months' => ['required_if:ask,equity', 'nullable', 'integer', 'min:'.$rules['min_vesting_months'], 'max:60'],
            'revenue_share_percent' => ['required_if:ask,revenue_share', 'nullable', 'numeric', 'gt:0', 'max:'.$rules['revenue_share_cap_percent']],
            'revenue_share_cap' => ['required_if:ask,revenue_share', 'nullable', 'integer', 'min:1000'],
            'notes' => ['nullable', 'string', 'max:600'],
            'support_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'publish' => ['boolean'],
        ], [
            'equity_percent.max' => 'The most a mentor may ask is '.$rules['equity_cap'].'% of the shares.',
            'vesting_months.min' => 'Shares must vest over at least '.$rules['min_vesting_months'].' months.',
            'revenue_share_percent.max' => 'A revenue share may be at most '.$rules['revenue_share_cap_percent'].'%.',
            'cash_max.gte' => 'The top of the range must be at least the bottom.',
        ]);
        $validator->after(function (Validator $v) use ($request): void {
            if ($request->input('kind') === 'adviser' && (int) $request->input('cash_max') > 0) {
                $v->errors()->add('kind', 'Choose Builder if you put money into the prototype.');
            }
        });
        $data = $validator->validate();
        $ask = $data['ask'];
        $offer = MentorOffer::updateOrCreate(['mentor_id' => $user->id], [
            'kind' => $data['kind'], 'hours_per_month' => $data['hours_per_month'], 'cash_min' => $data['cash_min'] ?? null, 'cash_max' => $data['cash_max'] ?? null,
            'services' => array_values($data['services'] ?? []), 'ask' => $ask,
            'equity_percent' => $ask === 'equity' ? $data['equity_percent'] : null, 'vesting_months' => $ask === 'equity' ? $data['vesting_months'] : null,
            'revenue_share_percent' => $ask === 'revenue_share' ? $data['revenue_share_percent'] : null, 'revenue_share_cap' => $ask === 'revenue_share' ? $data['revenue_share_cap'] : null,
            'notes' => $data['notes'] ?? null, 'support_months' => $data['support_months'] ?? null,
        ]);
        $offer->update(['published_at' => ($data['publish'] ?? true) ? ($offer->published_at ?? now()) : null]);
        app(RecordAuditEvent::class)->handle('mentor_offer.saved', $offer, [], $offer->terms());

        return back()->with('success', 'Saved. Teams see your offer before they apply.');
    }

    /** Teams compare up to three mentors' offers before they apply. */
    public function compare(Request $request): Response
    {
        $ids = collect((array) $request->query('mentors'))->map(fn ($id): int => (int) $id)->filter()->unique()->take(self::MAX_COMPARE);
        $mentors = MentorVetting::listed()->with('user:id,name')->whereIn('id', $ids)->get();

        return Inertia::render('mentorship/compare', [
            'mentors' => $mentors->map(fn (MentorProfile $m): array => [
                'id' => $m->id, 'name' => $m->user->name, 'headline' => $m->headline, 'sectors' => $m->sectors ?? [],
                'offer' => MentorOffers::card($m->user_id), 'track' => MentorOffers::trackRecord($m->user_id),
            ])->values(),
            'max' => self::MAX_COMPARE,
        ]);
    }

    /** The ledger: the team's mentors record what they put in; the team sees it and decides whether investors may. */
    public function ledger(Request $request, Team $team): Response
    {
        $user = $this->user($request);
        $isMentor = $this->mentors($team)->contains($user->id);
        abort_unless($isMentor || $team->isMember($user), 403);
        $entries = MentorInvestment::with('mentor:id,name')->where('team_id', $team->id)->orderByDesc('spent_on')->get();

        return Inertia::render('mentorship/ledger', [
            'workspace' => $request->routeIs('mentorship.workspace.money') && Workspace::mentorship($team) !== null ? Workspace::frame($team, $user) : null,
            'team' => ['slug' => $team->slug, 'name' => $team->name, 'shared' => $team->mentor_investment_shared_at !== null],
            'isMentor' => $isMentor, 'isLead' => $team->isLead($user),
            'entries' => $entries->map(fn (MentorInvestment $i): array => [...$i->toRow(), 'mentor' => $i->mentor->name, 'mine' => $i->mentor_id === $user->id]),
            'total' => (int) $entries->sum('amount'), 'verified' => (int) $entries->whereNotNull('verified_at')->sum('amount'),
            'categories' => MentorInvestment::CATEGORIES,
            // S30 Money requests, newest first, and whether this person can ask (a team member with a mentor).
            'requests' => MoneyRequest::with(['requester:id,name', 'team:id,slug'])->where('team_id', $team->id)
                ->when($isMentor && ! $team->isMember($user), fn ($q) => $q->where('mentor_id', $user->id))->latest()->get()
                ->map(fn (MoneyRequest $m): array => MoneyRequestController::row($m, $user))->values(),
            'canRequest' => $team->isMember($user) && $team->activeMentorship() !== null,
            'payees' => MoneyRequest::PAYEES,
            // S44 Whose money this is, and whose name a stake goes under.
            'fund' => $isMentor && ($f = Funds::activeFor($user->id)) !== null ? ['name' => $f->name, 'funder' => $f->funderName()] : null,
            'stake' => ($ms = Workspace::mentorship($team)) !== null ? Funds::stakeSentence($ms) : null,
        ]);
    }

    public function record(Request $request, Team $team): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->mentors($team)->contains($user->id), 403);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(MentorInvestment::CATEGORIES))],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:300'],
            'receipt' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);
        $path = $request->file('receipt')?->store('mentor-receipts', ['disk' => DocumentStorage::disk()]);
        // S44 Money from the mentor's fund unless they say it is their own.
        $fund = $request->boolean('own_money') ? null : Funds::activeFor($user->id);
        MentorInvestment::create([...collect($data)->except('receipt')->all(), 'mentor_id' => $user->id, 'team_id' => $team->id, 'receipt_path' => $path ?: null,
            'mentor_fund_id' => $fund?->id]);

        return back();
    }

    public function forget(Request $request, Team $team, MentorInvestment $investment): RedirectResponse
    {
        abort_unless($investment->team_id === $team->id && $investment->mentor_id === $this->user($request)->id && $investment->verified_at === null, 404);
        if ($investment->receipt_path !== null) {
            Storage::disk(DocumentStorage::disk())->delete($investment->receipt_path);
        }
        $investment->delete();

        return back();
    }

    /** The team lead decides whether investors see the mentors' total on the venture passport. */
    public function share(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->isLead($this->user($request)), 403);
        $share = $request->boolean('share');
        $team->update(['mentor_investment_shared_at' => $share ? now() : null]);
        app(RecordAuditEvent::class)->handle('team.mentor_investment_'.($share ? 'shared' : 'hidden'), $team);

        return back();
    }

    public function admin(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/mentor-investments', [
            'entries' => MentorInvestment::with(['mentor:id,name', 'team:id,name'])->orderByRaw('verified_at is not null')->latest()->limit(100)->get()
                ->map(fn (MentorInvestment $i): array => [...$i->toRow(), 'mentor' => $i->mentor->name, 'team' => $i->team->name]),
            'rules' => MentorOffers::rules(),
            // S30 Payments a team says it did not receive: HQ follows them up.
            'problems' => MoneyRequest::with(['team:id,name,slug', 'mentor:id,name'])->where('status', 'problem')->latest('updated_at')->get()
                ->map(fn (MoneyRequest $m): array => ['id' => $m->id, 'team' => $m->team->name, 'teamSlug' => $m->team->slug, 'mentor' => $m->mentor->name,
                    'amount' => $m->amount, 'reference' => $m->payment_reference, 'paidOn' => $m->paid_on?->format('j M Y'), 'note' => $m->problem_note,
                    'proofUrl' => $m->proof_path ? route('mentorship.money.file', [$m->team->slug, $m->id, 'proof'], false) : null])->values(),
        ]);
    }

    public function verify(Request $request, MentorInvestment $investment): RedirectResponse
    {
        Gate::authorize('staff');
        $verify = $request->boolean('verify', true);
        if ($verify && $investment->receipt_path === null) {
            return back()->withErrors(['verify' => 'There is no receipt to check. Ask the mentor to add one.']);
        }
        $investment->update(['verified_at' => $verify ? now() : null, 'verified_by' => $verify ? $request->user()?->getKey() : null]);
        app(RecordAuditEvent::class)->handle('mentor_investment.'.($verify ? 'verified' : 'unverified'), $investment);

        return back();
    }

    public function receipt(MentorInvestment $investment): StreamedResponse
    {
        Gate::authorize('staff');
        abort_if($investment->receipt_path === null, 404);

        return Storage::disk(DocumentStorage::disk())->download($investment->receipt_path);
    }

    /** Admin → Mentor terms: the securities lawyer's numbers. */
    public function saveRules(Request $request): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'equity_cap' => ['required', 'numeric', 'between:0,49'], 'min_vesting_months' => ['required', 'integer', 'between:0,60'],
            'revenue_share_cap_percent' => ['required', 'numeric', 'between:0,30'],
        ]);
        $before = MentorOffers::rules();
        SiteSettings::set('mentor_terms', $data);
        app(RecordAuditEvent::class)->handle('mentor_terms.updated', $request->user() ?? new User, $before, $data);

        return back();
    }

    /** @return Collection<int, int> */
    private function mentors(Team $team): Collection
    {
        return Mentorship::where('team_id', $team->id)->pluck('mentor_id');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
