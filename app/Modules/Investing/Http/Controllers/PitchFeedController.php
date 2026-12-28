<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Support\Industries;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Models\WatchlistItem;
use App\Modules\Investing\Support\AngelAcademy;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Ai\DashboardCopilot;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Enums\DealType;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Models\DataRoomFolder;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\NdaAcceptance;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ConflictCheck;
use App\Modules\Ventures\Support\DataRoomChecklist;
use App\Modules\Ventures\Support\ListingView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S5-C1 investor dashboard, pitch feed, watchlist and pitch detail; S5-C2 AI data-room summary. */
class PitchFeedController extends Controller
{
    public const SUMMARY_PROMPT = <<<'TXT'
You help an investor prepare to speak with the founders of a South African early-stage venture.
From the pitch, the due-diligence summary and the data-room index below, write in plain English:
1. Summary: five short lines on what the venture does, its traction and what it is raising.
2. Data room: what is there and what is missing or thin.
3. Questions to ask: eight specific questions for the founders, based on gaps and risks you see.
Do not recommend whether to invest and do not predict returns. Say "not stated" rather than guessing.
TXT;

    public function dashboard(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('investor'), 403);
        $profile = InvestorAccess::profile($user);
        if ($profile?->onboarded_at === null) {
            return to_route('investing.onboarding');
        }
        $verified = InvestorAccess::isVerified($user);
        $watching = $this->watching($user);

        $listed = $verified ? PitchFeed::query($user, [])->limit(60)->get() : collect();
        $cards = $listed->map(fn (Venture $v): array => PitchFeed::card($v, $watching, $profile));
        $matches = $cards->filter(fn (array $c): bool => $c['match'] !== null && $c['match']['met'] === $c['match']['of'])->take(6)->values();

        return Inertia::render('investing/dashboard', [
            'verified' => $verified,
            'locked' => InvestorAccess::lockedReason($user),
            'member' => $profile->isMember(),
            'counts' => ['listed' => $verified ? PitchFeed::listed()->count() : 0, 'watching' => count($watching),
                'ndas' => NdaAcceptance::where('user_id', $user->id)->distinct()->count('venture_id')],
            'matches' => $matches,
            'watchlist' => $cards->filter(fn (array $c): bool => $c['watching'])->values(),
            'newest' => $cards->take(4)->values(),
            // S6-C2: verified rounds the investor took part in, and their privacy choices.
            'portfolio' => InvestorPortfolioController::holdings($user),
            'portfolioSettings' => ['public' => $profile->portfolio_public, 'amounts' => $profile->portfolio_amounts, 'url' => '/investors/'.$user->id],
            // S8-B1 the optional Angel Investor Academy.
            'academy' => ['certificate' => AngelAcademy::certificate($user), 'courseUrl' => AngelAcademy::courseUrl()],
            'briefing' => DashboardCopilot::state($user, 'investor'),
            'recentRooms' => NdaAcceptance::with('venture:id,slug,name')->where('user_id', $user->id)->latest('accepted_at')->limit(5)->get()
                ->map(fn (NdaAcceptance $n): array => ['slug' => $n->venture->slug, 'name' => $n->venture->name, 'acceptedOn' => $n->accepted_at->format('j M Y')])
                ->unique('slug')->values(),
        ]);
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        if (! InvestorAccess::isVerified($user)) {
            return to_route('investing.dashboard');
        }
        $filters = $request->validate([
            'sector' => ['nullable', 'string', 'max:60'], 'stage' => ['nullable', Rule::enum(VentureStage::class)],
            'province' => ['nullable', 'string', 'max:40'], 'deal_type' => ['nullable', Rule::enum(DealType::class)],
            'raise' => ['nullable', Rule::in(array_keys(PitchFeed::RAISE_SIZES))], 'watching' => ['nullable', 'boolean'], 'showcase' => ['nullable', 'boolean'],
        ]);
        $watching = $this->watching($user);
        $profile = InvestorAccess::profile($user);
        $page = PitchFeed::query($user, $filters)->paginate(12)->withQueryString();

        return Inertia::render('investing/feed', [
            'pitches' => $page->through(fn (Venture $v): array => PitchFeed::card($v, $watching, $profile)),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'options' => [
                'sectors' => Industries::slugs(), 'provinces' => Province::options(),
                'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
                'dealTypes' => collect(DealType::cases())->mapWithKeys(fn (DealType $d): array => [$d->value => $d->label()]),
                'raise' => collect(PitchFeed::RAISE_SIZES)->map(fn (array $r): string => $r['label']),
            ],
        ]);
    }

    public function show(Request $request, Venture $venture): Response|RedirectResponse
    {
        $user = $this->user($request);
        if (! InvestorAccess::isVerified($user)) {
            return to_route('investing.dashboard');
        }
        abort_unless(PitchFeed::listed()->whereKey($venture->id)->exists(), 404);

        $answer = PitchLinkAnswer::where('user_id', $user->id)->where('venture_id', $venture->id)->first();
        if ($answer === null) {
            // ★ Investors say whether they are linked to the venture before they see the pitch.
            return Inertia::render('investing/declare', [
                'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'tagline' => $venture->tagline],
                'relationships' => ConflictDeclaration::RELATIONSHIPS,
            ]);
        }

        $member = InvestorAccess::canOpenDataRooms($user);
        $ndaDone = ! $venture->nda_required || NdaAcceptance::where('venture_id', $venture->id)->where('user_id', $user->id)->where('nda_hash', $venture->ndaHash())->exists();
        $summary = AiInteraction::where('user_id', $user->id)->where('purpose', 'data_room_summary')->where('subject_type', $venture->getMorphClass())
            ->where('subject_id', $venture->id)->whereIn('status', [AiInteraction::DRAFT, AiInteraction::APPROVED])->latest('id')->first();

        // S54 A pitch the team sent to this investor: mark it seen, and show the team's note and the certificate.
        $intro = PitchIntroduction::where('venture_id', $venture->id)->where('investor_id', $user->id)->whereNotNull('sent_at')->first();
        if ($intro !== null && $intro->viewed_at === null) {
            $intro->forceFill(['viewed_at' => now()])->save();
        }
        $certificate = $venture->team !== null ? VentureBuilder::certificate($venture->team) : null;

        return Inertia::render('investing/pitch', [
            'slug' => $venture->slug,
            'introduction' => $intro === null ? null : ['message' => $intro->message, 'sentOn' => $intro->sent_at?->format('j M Y')],
            'certificate' => $certificate === null ? null : ['url' => '/certificates/'.$certificate->code, 'issuedOn' => $certificate->issued_at->format('j M Y')],
            'listing' => ListingView::for($venture),
            'watching' => WatchlistItem::where('user_id', $user->id)->where('venture_id', $venture->id)->exists(),
            'conflicts' => ConflictCheck::reasons($user, $venture),
            'linked' => $answer->linked,
            'dataRoom' => [
                'canOpen' => $member, 'locked' => $member ? null : InvestorAccess::lockedReason($user),
                'ndaRequired' => $venture->nda_required, 'ndaAccepted' => $ndaDone,
                'documents' => $member && $ndaDone ? $venture->documents()->whereNotNull('folder_id')->count() : null,
            ],
            'workspace' => '/investor/pitches/'.$venture->slug.'/workspace',
            'summary' => $summary === null ? null : ['id' => $summary->id, 'text' => $summary->final_output ?? $summary->output, 'at' => $summary->created_at?->format('j M Y H:i'),
                'kept' => $summary->status === AiInteraction::APPROVED],
        ]);
    }

    /** The data room as an investor sees it: folders and files. Opening needs the member plan and the NDA. */
    public function dataRoom(Request $request, Venture $venture, DocumentStorage $storage): Response|RedirectResponse
    {
        $user = $this->user($request);
        Gate::authorize('view', $venture);
        if (! PitchLinkAnswer::where('user_id', $user->id)->where('venture_id', $venture->id)->exists()) {
            return to_route('investing.pitches.show', $venture);
        }
        if ($venture->nda_required && ! NdaAcceptance::where('venture_id', $venture->id)->where('user_id', $user->id)->where('nda_hash', $venture->ndaHash())->exists()) {
            return to_route('ventures.nda.show', ['venture' => $venture, 'back' => '/investor/pitches/'.$venture->slug.'/data-room']);
        }
        $venture->load(['folders', 'documents']);

        return Inertia::render('investing/data-room', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'folders' => $venture->folders->map(fn (DataRoomFolder $f): array => [
                'name' => $f->name,
                'documents' => $venture->documents->where('folder_id', $f->id)->values()->map(fn (Document $d): array => [
                    'id' => $d->id, 'name' => $d->original_name, 'size' => $d->size, 'uploadedAt' => $d->created_at->format('j M Y'),
                    'url' => $storage->temporaryLink($d),
                    'stamped' => in_array(strtolower(pathinfo($d->original_name, PATHINFO_EXTENSION)), ['pdf', 'png', 'jpg', 'jpeg'], true),
                ]),
            ])->filter(fn (array $f): bool => $f['documents']->isNotEmpty())->values(),
            'checklist' => DataRoomChecklist::progress($venture),
        ]);
    }

    public function answerLink(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(InvestorAccess::isVerified($user) && PitchFeed::listed()->whereKey($venture->id)->exists(), 403);
        $data = $request->validate([
            'linked' => ['required', 'boolean'],
            'relationship' => ['required_if:linked,true', 'nullable', Rule::in(array_keys(ConflictDeclaration::RELATIONSHIPS))],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($user, $venture, $data): void {
            $declaration = null;
            if ($data['linked']) {
                $declaration = ConflictDeclaration::create([
                    'user_id' => $user->id, 'subject_type' => 'venture', 'subject_id' => $venture->id, 'subject_label' => $venture->name,
                    'relationship' => $data['relationship'], 'details' => $data['details'] ?? null,
                ]);
            }
            PitchLinkAnswer::updateOrCreate(['user_id' => $user->id, 'venture_id' => $venture->id], [
                'linked' => (bool) $data['linked'], 'conflict_declaration_id' => $declaration?->id, 'answered_at' => now(),
            ]);
        });
        app(RecordAuditEvent::class)->handle('pitch.link_answered', $venture, [], ['linked' => (bool) $data['linked'], 'relationship' => $data['relationship'] ?? null]);

        return to_route('investing.pitches.show', $venture);
    }

    public function watch(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(InvestorAccess::isVerified($user) && PitchFeed::listed()->whereKey($venture->id)->exists(), 403);
        $existing = WatchlistItem::where('user_id', $user->id)->where('venture_id', $venture->id)->first();
        $existing === null ? WatchlistItem::create(['user_id' => $user->id, 'venture_id' => $venture->id]) : $existing->delete();

        return back();
    }

    /** ★ AI data-room summary with questions to ask, for this investor only, labelled as AI. */
    public function summarise(Request $request, Venture $venture, AiAssistant $ai): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(InvestorAccess::canOpenDataRooms($user) && PitchFeed::listed()->whereKey($venture->id)->exists(), 403);
        if ($venture->nda_required && ! NdaAcceptance::where('venture_id', $venture->id)->where('user_id', $user->id)->where('nda_hash', $venture->ndaHash())->exists()) {
            return to_route('ventures.nda.show', ['venture' => $venture, 'back' => '/investor/pitches/'.$venture->slug]);
        }

        $this->drafts($user, $venture)->each(fn (AiInteraction $i) => $ai->discard($i, $user));
        $ai->draft('data_room_summary', AiPrompts::get('data_room_summary'), $this->summaryInput($venture), $user, $venture);
        app(RecordAuditEvent::class)->handle('pitch.ai_summary', $venture);

        return back();
    }

    public function dismissSummary(Request $request, Venture $venture, AiAssistant $ai): RedirectResponse
    {
        $user = $this->user($request);
        $this->drafts($user, $venture)->each(fn (AiInteraction $i) => $ai->discard($i, $user));

        return back();
    }

    /** @return Collection<int, AiInteraction> */
    private function drafts(User $user, Venture $venture)
    {
        return AiInteraction::where('user_id', $user->id)->where('purpose', 'data_room_summary')->where('subject_type', $venture->getMorphClass())
            ->where('subject_id', $venture->id)->where('status', AiInteraction::DRAFT)->get();
    }

    private function summaryInput(Venture $venture): string
    {
        $listing = ListingView::for($venture);
        $text = 'Venture: '.$venture->name.' ('.($venture->sector ?? 'sector not stated').', '.$venture->stage->value.', '.($venture->province ?? 'province not stated').")\n";
        $text .= 'Tagline: '.($venture->tagline ?? 'not stated')."\n";
        foreach ($listing['sections'] as $section) {
            $text .= "\n".$section['label'].":\n".$section['text']."\n";
        }
        if ($listing['deal'] !== null) {
            $text .= "\nDeal: ".$listing['deal']['type'].', raising R'.number_format((int) $listing['deal']['amount'], 0, '.', ' ')."\n";
            foreach ($listing['deal']['useOfFunds'] as $use) {
                $text .= '- '.$use['label'].': R'.number_format((int) $use['amount'], 0, '.', ' ')."\n";
            }
        }
        if ($listing['review'] !== null) {
            $text .= "\nDue diligence risk grade: ".($listing['review']['gradeLabel'] ?? 'not graded')."\nInvestment thesis: ".($listing['review']['thesis'] ?? 'none')."\n";
        }
        $text .= "\nData room index:\n";
        $venture->documents()->whereNotNull('folder_id')->with('folder:id,name')->orderBy('folder_id')->get()->each(function (Document $d) use (&$text): void {
            $text .= '- '.($d->folder->name ?? 'Unfiled').': '.$d->original_name."\n";
        });
        $missing = collect(DataRoomChecklist::progress($venture)['items'])->reject(fn (array $i): bool => $i['done'])->pluck('label');
        $text .= "\nRequired documents still missing: ".($missing->isEmpty() ? 'none' : $missing->implode(', '))."\n";

        return $text;
    }

    /** @return list<int> */
    private function watching(User $user): array
    {
        return WatchlistItem::where('user_id', $user->id)->pluck('venture_id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
