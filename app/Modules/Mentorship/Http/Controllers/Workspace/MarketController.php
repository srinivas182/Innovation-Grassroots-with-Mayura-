<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorMeeting;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Investing\Support\InvestorMatches;
use App\Modules\Mentorship\Models\RecordSignature;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S54 Minutes 28 Dec: the "Investors & buyers" tab. After the Venture Builder certificate the team registers the company
 * with a service provider, lists its pitch, sees the investors that fit, sends them the pitch, answers questions and
 * accepts or declines interest, and sees offers from idea buyers. Investors never see this tab or the workspace.
 */
class MarketController extends Controller
{
    public function index(Request $request, Team $team): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Workspace::canView($user, $team), 403);
        $mentorship = Workspace::mentorship($team);
        $certificate = VentureBuilder::certificate($team);
        $memberIds = $team->members()->pluck('users.id')->all();
        $venture = $this->venture($team);
        $pitch = $venture === null ? null : Pitch::where('venture_id', $venture->id)->first();
        $listed = $venture !== null && $pitch?->status === 'listed' && $venture->status->value === 'live';
        // An existing business HQ let in (no certificate needed) is unlocked too.
        $unlocked = $certificate !== null || ! VentureBuilder::enforced() || $venture?->market_access_at !== null;
        $hasPrototype = $mentorship !== null && collect(JourneyCertificates::confirmable($mentorship))->firstWhere('key', 'confirm:prototype')['ready'] === true;
        $signed = fn (string $item): int => $mentorship === null ? 0 : RecordSignature::where('mentorship_id', $mentorship->id)->where('item', $item)->count();

        return Inertia::render('workspace/market', [
            'frame' => Workspace::frame($team, $user),
            'certificate' => $certificate === null ? null : ['code' => $certificate->code, 'issuedOn' => $certificate->issued_at->format('j M Y'), 'url' => '/certificates/'.$certificate->code],
            'unlocked' => $unlocked,
            // S58 Issues 30 Dec: the first step is the team adding its prototype, so it is clear what to do and where.
            'journey' => [
                ['label' => 'The team adds its working prototype on the Record tab', 'done' => $hasPrototype],
                ['label' => 'Prototype signed off by the team and the mentor', 'done' => $signed('confirm:prototype') >= 2],
                ['label' => 'Moved to Venture Builder: both sides sign on the Record tab', 'done' => $signed('confirm:venture') >= 2],
            ],
            'company' => [
                'venture' => $venture === null ? null : [
                    'slug' => $venture->slug, 'name' => $venture->name, 'status' => $venture->status->value, 'legalName' => $venture->legal_name, 'cipc' => $venture->cipc_number,
                ],
                'quotes' => QuoteRequest::with('provider:id,business_name')->whereIn('user_id', $memberIds)->latest('id')->limit(5)->get()->map(fn (QuoteRequest $q): array => [
                    'id' => $q->id, 'provider' => $q->provider->business_name ?? 'Provider', 'status' => $q->status, 'amount' => $q->amount,
                ]),
            ],
            'pitch' => $venture === null ? null : [
                'status' => $pitch->status ?? 'none', 'listed' => $listed, 'amount' => $pitch?->amount,
                'editUrl' => '/ventures/'.$venture->slug.'/pitch', 'investorsUrl' => '/ventures/'.$venture->slug.'/investors',
            ],
            'matches' => $unlocked && $venture !== null ? InvestorMatches::for($venture) : [],
            'replies' => $venture === null ? null : $this->replies($venture),
            'ideas' => $this->ideas($memberIds, $unlocked),
            'canAct' => $team->isMember($user),
        ]);
    }

    /** Send the listed pitch to one matched investor, with a short note. */
    public function send(Request $request, Team $team, Notifier $notifier): RedirectResponse
    {
        [$user, $venture] = $this->actor($request, $team);
        abort_unless(Pitch::where('venture_id', $venture->id)->where('status', 'listed')->exists() && $venture->status->value === 'live', 422,
            'Your pitch must be approved by HQ and listed first.');
        $data = $request->validate(['investor_id' => ['required', 'integer'], 'message' => ['nullable', 'string', 'max:600']]);
        $investor = User::findOrFail($data['investor_id']);
        abort_unless(InvestorMatches::isMatch($venture, $investor), 403);

        $intro = PitchIntroduction::firstOrNew(['venture_id' => $venture->id, 'investor_id' => $investor->id]);
        if ($intro->sent_at !== null) {
            return back()->withErrors(['investor_id' => 'You already sent your pitch to this investor.']);
        }
        $intro->fill(['sent_by' => $user->id, 'message' => $data['message'] ?? null, 'sent_at' => now()])->save();
        $notifier->send($investor, Category::Funding, $venture->name.' sent you their pitch',
            ($data['message'] ?? null) ?: 'A Venture Builder certified team thinks it fits what you invest in.', '/investor/pitches/'.$venture->slug, 'Open the pitch');
        app(RecordAuditEvent::class)->handle('pitch.sent', $venture, [], ['investor_id' => $investor->id]);

        return back()->with('status', 'Pitch sent. The investor was told.');
    }

    /** Accept or decline an investor who said they are interested. */
    public function respond(Request $request, Team $team, User $investor, Notifier $notifier): RedirectResponse
    {
        [$user, $venture] = $this->actor($request, $team);
        $latest = InvestorDecision::latestFor($venture->id)[$investor->id] ?? null;
        abort_unless(in_array($latest, ['interested', 'invest'], true), 403);
        $data = $request->validate([
            'response' => ['required', Rule::in(['accepted', 'declined'])],
            'reason' => ['required_if:response,declined', 'nullable', 'string', 'max:500'],
        ]);
        PitchIntroduction::updateOrCreate(['venture_id' => $venture->id, 'investor_id' => $investor->id], [
            'founder_response' => $data['response'], 'founder_reason' => $data['reason'] ?? null, 'responded_by' => $user->id, 'responded_at' => now(),
        ]);
        $accepted = $data['response'] === 'accepted';
        $notifier->send($investor, Category::Funding, $accepted ? $venture->name.' would like to talk' : $venture->name.' replied to your interest',
            $accepted ? 'The team accepted your interest. Ask for a meeting in the deal workspace.' : 'The team decided not to go ahead. Reason: '.$data['reason'],
            '/investor/pitches/'.$venture->slug.'/workspace', $accepted ? 'Ask for a meeting' : 'Open');
        app(RecordAuditEvent::class)->handle('investor.'.$data['response'], $venture, [], ['investor_id' => $investor->id]);

        return back()->with('status', $accepted ? 'Accepted. The investor can now ask for a meeting.' : 'Declined. The investor was told why.');
    }

    /** @return array<string, mixed> */
    private function replies(Venture $venture): array
    {
        $latest = InvestorDecision::latestFor($venture->id);
        $intros = PitchIntroduction::where('venture_id', $venture->id)->get()->keyBy('investor_id');
        $interested = array_keys(array_filter($latest, fn (string $d): bool => $d !== 'pass'));

        return [
            'interested' => User::whereIn('id', $interested)->get(['id', 'name'])->map(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'decision' => InvestorDecision::DECISIONS[$latest[$u->id]] ?? $latest[$u->id],
                'response' => $intros->get($u->id)?->founder_response, 'reason' => $intros->get($u->id)?->founder_reason,
            ])->values(),
            // Pass reasons reach the team without the investor's name.
            'passed' => InvestorDecision::where('venture_id', $venture->id)->where('decision', 'pass')->latest('id')->get()
                ->filter(fn (InvestorDecision $d): bool => ($latest[$d->user_id] ?? null) === 'pass')->unique('user_id')
                ->map(fn (InvestorDecision $d): array => ['reason' => InvestorDecision::PASS_REASONS[(string) $d->reason] ?? 'Another reason', 'comment' => $d->comment])->values(),
            'questionsWaiting' => InvestorQuestion::where('venture_id', $venture->id)->whereNull('answer')->count(),
            'meetingsWaiting' => InvestorMeeting::where('venture_id', $venture->id)->where('status', 'requested')->count(),
            'sent' => $intros->whereNotNull('sent_at')->count(),
        ];
    }

    /**
     * @param  list<int>  $memberIds
     * @return list<array<string, mixed>>
     */
    private function ideas(array $memberIds, bool $unlocked): array
    {
        return Idea::whereIn('owner_id', $memberIds)->where('deal', '!=', 'team')->latest('id')->get()->map(fn (Idea $i): array => [
            'slug' => $i->slug, 'title' => $i->title, 'status' => $i->status, 'visible' => $i->status === 'listed',
            'offers' => IdeaOffer::where('idea_id', $i->id)->latest('id')->get()->map(fn (IdeaOffer $o): array => [
                'id' => $o->id, 'amount' => $o->amount, 'deal' => $o->deal, 'status' => $o->status, 'statusLabel' => IdeaOffer::STATUSES[$o->status] ?? $o->status,
                'url' => '/idea-offers/'.$o->id,
            ])->all(),
        ])->all();
    }

    private function venture(Team $team): ?Venture
    {
        return Venture::where('team_id', $team->id)->oldest('id')->first();
    }

    /** @return array{0: User, 1: Venture} */
    private function actor(Request $request, Team $team): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($team->isMember($user), 403);
        $venture = $this->venture($team);
        abort_if($venture === null, 404);
        abort_unless(VentureBuilder::certificate($team) !== null || ! VentureBuilder::enforced() || $venture->market_access_at !== null, 403, VentureBuilder::LOCKED);

        return [$user, $venture];
    }
}
