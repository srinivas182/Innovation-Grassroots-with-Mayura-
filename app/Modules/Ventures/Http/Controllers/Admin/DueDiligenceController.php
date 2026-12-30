<?php

namespace App\Modules\Ventures\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\ReviewItem;
use App\Modules\Ventures\Models\ReviewMessage;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\ConflictCheck;
use App\Modules\Ventures\Support\ListingFee;
use App\Modules\Ventures\Support\ListingView;
use App\Modules\Ventures\Support\ReviewNotifications;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** PT-04 due-diligence queue and PT-05 workspace. A conflicted reviewer can read but not act. */
class DueDiligenceController extends Controller
{
    public const THESIS_PROMPT = 'You are an analyst at a South African early-stage investment platform. From the founders\' pitch and the reviewer\'s checklist notes, '
        .'write a first draft of an investment thesis in plain English, under 300 words, with these headings: Why this could work; Main risks; What would change our view. '
        .'Be balanced and specific. Use only the information given; do not invent figures, customers or people. A person will edit this draft.';

    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $staff = $this->user($request);
        $row = fn (VentureReview $r): array => [
            'id' => $r->id, 'venture' => $r->venture->name, 'round' => $r->round, 'status' => $r->status, 'assignee' => $r->assignee?->name,
            'waiting' => $r->submitted_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE), 'due' => $r->due_at->format('j M Y'),
            'late' => $r->isLate(), 'conflicted' => ConflictCheck::conflicted($staff, $r->venture), 'decided' => $r->decided_at?->format('j M Y'),
        ];

        return Inertia::render('admin/reviews/index', [
            'active' => VentureReview::with(['venture', 'assignee:id,name'])->whereIn('status', VentureReview::ACTIVE)->orderBy('due_at')->get()->map($row),
            'recent' => VentureReview::with(['venture', 'assignee:id,name'])->whereNotIn('status', VentureReview::ACTIVE)->latest('decided_at')->limit(20)->get()->map($row),
            'targetDays' => (int) config('ventures.review.target_days'),
        ]);
    }

    public function show(Request $request, VentureReview $review): Response
    {
        Gate::authorize('staff');
        $staff = $this->user($request);
        $review->load(['venture', 'items', 'messages.user:id,name', 'assignee:id,name']);
        $conflicts = ConflictCheck::reasons($staff, $review->venture);

        return Inertia::render('admin/reviews/show', [
            'review' => [
                'id' => $review->id, 'round' => $review->round, 'status' => $review->status, 'active' => $review->isActive(),
                'assignee' => $review->assignee?->name, 'mine' => $review->assigned_to === $staff->id, 'grade' => $review->risk_grade, 'thesis' => $review->thesis,
                'submitted' => $review->submitted_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'due' => $review->due_at->format('j M Y'), 'late' => $review->isLate(),
                'note' => $review->decision_note,
            ],
            'listing' => ListingView::for($review->venture),
            'ventureSlug' => $review->venture->slug,
            'areas' => collect((array) config('ventures.review.checklist'))->map(fn ($g, $area): array => [
                'key' => $area, 'label' => is_array($g) ? $g['label'] : $area,
                'items' => $review->items->where('area', $area)->values()->map(fn (ReviewItem $i): array => ['id' => $i->id, 'label' => $i->label, 'status' => $i->status, 'note' => $i->note]),
            ])->values(),
            'grades' => VentureReview::GRADES,
            'messages' => $review->messages->map(fn (ReviewMessage $m): array => ['id' => $m->id, 'body' => $m->body, 'fromStaff' => $m->from_staff, 'by' => $m->user?->name, 'at' => $m->created_at->diffForHumans()]),
            'conflicts' => $conflicts,
            // S59 Minutes of 30 Dec, point 10: the venture's registration (company details) and documents, to check one by one.
            'company' => [
                'legalName' => $review->venture->legal_name, 'cipc' => $review->venture->cipc_number, 'kind' => $review->venture->kind,
                'founder' => $review->venture->creator?->name, 'submitted' => $review->venture->submitted_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M Y'),
            ],
            'documents' => $review->venture->documents()->with('folder:id,name')->latest()->get()->map(fn (Document $d): array => [
                'id' => $d->id, 'name' => $d->original_name, 'folder' => $d->folder->name ?? 'Other', 'size' => $d->size,
                'uploaded' => $d->created_at->format('j M Y'), 'url' => app(DocumentStorage::class)->temporaryLink($d),
                'status' => $d->review_status, 'note' => $d->review_note,
            ])->values(),
            'draft' => AiInteraction::where('subject_type', $review->getMorphClass())->where('subject_id', $review->id)->where('purpose', 'review_thesis')
                ->where('status', AiInteraction::DRAFT)->latest('id')->first()?->only(['id', 'output']),
        ]);
    }

    /**
     * S59 HQ checks one document: verified, or the founder must upload a new one (with the reason). The founder sees the
     * result on the venture's Documents step and is told when a new file is needed.
     */
    public function document(Request $request, VentureReview $review, Document $document): RedirectResponse
    {
        Gate::authorize('staff');
        abort_unless($document->documentable_type === $review->venture->getMorphClass() && $document->documentable_id === $review->venture_id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['verified', 'resubmit'])], 'note' => ['required_if:status,resubmit', 'nullable', 'string', 'max:300']],
            ['note.required_if' => 'Say what is wrong, so the founder knows what to upload.']);
        $document->update(['review_status' => $data['status'], 'review_note' => $data['note'] ?? null, 'reviewed_by' => $this->user($request)->id, 'reviewed_at' => now()]);
        app(RecordAuditEvent::class)->handle('venture.document_'.$data['status'], $document, [], ['review' => $review->id]);
        if ($data['status'] === 'resubmit' && $review->venture->creator !== null) {
            app(Notifier::class)->send($review->venture->creator, Category::Ventures, 'HQ needs a new document for '.$review->venture->name,
                '"'.$document->original_name.'": '.$data['note'], '/ventures/'.$review->venture->slug.'/setup/documents', 'Upload a new file', urgent: true);
        }

        return back()->with('status', $data['status'] === 'verified' ? 'Document verified.' : 'Marked “new file needed”. The founder was told why.');
    }

    public function assign(Request $request, VentureReview $review): RedirectResponse
    {
        $staff = $this->actor($request, $review);
        $review->update(['assigned_to' => $staff->id, 'status' => 'in_review']);
        app(RecordAuditEvent::class)->handle('review.assigned', $review, [], ['to' => $staff->id]);

        return back();
    }

    public function updateItem(Request $request, VentureReview $review, ReviewItem $item): RedirectResponse
    {
        $this->actor($request, $review);
        abort_unless($item->venture_review_id === $review->id, 404);
        $item->update($request->validate(['status' => ['required', Rule::in(ReviewItem::STATUSES)], 'note' => ['nullable', 'string', 'max:2000']]));

        return back();
    }

    public function assess(Request $request, VentureReview $review): RedirectResponse
    {
        $this->actor($request, $review);
        $review->update($request->validate(['risk_grade' => ['nullable', Rule::in(array_keys(VentureReview::GRADES))], 'thesis' => ['nullable', 'string', 'max:6000']]));

        return back()->with('status', 'assessment-saved');
    }

    public function draftThesis(Request $request, VentureReview $review, AiAssistant $ai): RedirectResponse
    {
        $staff = $this->actor($request, $review);
        $listing = ListingView::for($review->venture);
        $input = 'Venture: '.$listing['name'].' ('.$listing['stage'].', '.($listing['sector'] ?? 'sector not given').")\n";
        foreach ($listing['sections'] as $section) {
            $input .= "\n## ".$section['label']."\n".$section['text']."\n";
        }
        $input .= "\n## Reviewer checklist\n";
        foreach ($review->items as $item) {
            $input .= '- '.$item->label.': '.$item->status.($item->note ? ' ('.$item->note.')' : '')."\n";
        }
        $ai->draft('review_thesis', AiPrompts::get('review_thesis'), Str::limit($input, 20000), $staff, $review);

        return back();
    }

    public function decideDraft(Request $request, VentureReview $review, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        $staff = $this->actor($request, $review);
        abort_unless($interaction->subject_type === $review->getMorphClass() && $interaction->subject_id === $review->id && $interaction->purpose === 'review_thesis', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'discard'])], 'text' => ['required_if:decision,accept', 'nullable', 'string', 'max:6000']]);
        if ($data['decision'] === 'discard') {
            $ai->discard($interaction, $staff);
        } else {
            $approved = $ai->approve($interaction, $staff, $data['text'] !== $interaction->output ? $data['text'] : null);
            $review->update(['thesis' => $approved->final_output]);
        }

        return back();
    }

    public function message(Request $request, VentureReview $review): RedirectResponse
    {
        $staff = $this->actor($request, $review);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $review->messages()->create(['user_id' => $staff->id, 'from_staff' => true, 'body' => $data['body']]);
        foreach (ReviewNotifications::founders($review->venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Ventures, 'The review team replied', $data['body'], '/ventures/'.$review->venture->slug.'/review', 'Read');
        }

        return back();
    }

    /** Approve and list, return with feedback, or reject. */
    public function decide(Request $request, VentureReview $review): RedirectResponse
    {
        $staff = $this->actor($request, $review);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'return', 'reject'])],
            'note' => ['required_unless:decision,approve', 'nullable', 'string', 'max:3000'],
        ], ['note.required_unless' => 'Tell the founders why, in a few sentences.']);
        $items = $review->items()->get();
        $venture = $review->venture;

        $problem = match ($data['decision']) {
            'approve' => match (true) {
                $items->contains('status', 'pending') => 'Check every item before approving.',
                $items->contains('status', 'fail') => 'An item failed. Return the pitch with feedback or reject it.',
                $review->risk_grade === null => 'Give a risk grade.',
                VentureBuilder::needsCertificate($venture) => 'This team does not have the Venture Builder certificate yet, so it cannot be listed for investors.',
                Str::length(trim((string) $review->thesis)) < 100 => 'Write the investment thesis (at least a short paragraph).',
                default => null,
            },
            'return' => $items->whereIn('status', ['concern', 'fail'])->filter(fn (ReviewItem $i): bool => filled($i->note))->isEmpty()
                ? 'Mark at least one item as a concern or fail, with a note, so the founders know what to fix.' : null,
            default => null,
        };
        if ($problem !== null) {
            return back()->withErrors(['decision' => $problem]);
        }

        $status = ['approve' => 'approved', 'return' => 'returned', 'reject' => 'rejected'][$data['decision']];
        // S6-C2: a venture that owes the listing package waits for it before going live.
        $feeDue = $status === 'approved' && ListingFee::required($venture);
        DB::transaction(function () use ($review, $venture, $staff, $status, $data, $feeDue): void {
            $review->update(['status' => $status, 'decided_by' => $staff->id, 'decided_at' => now(), 'decision_note' => $data['note'] ?? null, 'assigned_to' => $review->assigned_to ?? $staff->id]);
            $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
            [$ventureStatus, $pitchStatus] = match ($status) {
                'approved' => $feeDue ? [VentureStatus::InReview, 'awaiting_fee'] : [VentureStatus::Live, 'listed'],
                'returned' => [VentureStatus::Draft, 'returned'],
                default => [VentureStatus::Closed, 'rejected'],
            };
            $venture->update(['status' => $ventureStatus, 'listed_at' => $ventureStatus === VentureStatus::Live ? now() : $venture->listed_at]
                // S54 A business that applied directly reaches investors through this due diligence.
                + ($status === 'approved' && $venture->team_id === null && $venture->market_access_at === null ? ['market_access_at' => now(), 'market_access_note' => 'Approved by HQ due diligence'] : []));
            // A returned pitch needs the mentor's approval again after the fixes.
            $pitch->update(['status' => $pitchStatus] + ($status === 'returned' ? ['mentor_approved_at' => null, 'mentor_approved_by' => null] : []));
        });
        app(RecordAuditEvent::class)->handle('review.'.$status, $review, [], ['venture' => $venture->id, 'grade' => $review->risk_grade]);

        if ($status === 'approved' && $feeDue) {
            ReviewNotifications::notify($venture, $venture->name.' passed due diligence', 'Pay the listing package to go live for investors.', $venture->name.' passed due diligence');
        } elseif ($status === 'approved') {
            ReviewNotifications::notify($venture, $venture->name.' is approved and listed', 'Investors can now see your pitch.', $venture->name.' passed due diligence');
        } elseif ($status === 'returned') {
            ReviewNotifications::notify($venture, 'Your pitch needs changes', (string) $data['note'], $venture->name.' was returned with feedback: please help the team', urgent: true);
        } else {
            ReviewNotifications::notify($venture, 'Your pitch was not accepted', (string) $data['note'], $venture->name.' was not accepted');
        }

        return to_route('ventures.admin.reviews.index')->with('status', 'review-'.$status);
    }

    /** Staff who are not conflicted with the venture, on a review still open. */
    private function actor(Request $request, VentureReview $review): User
    {
        Gate::authorize('staff');
        $staff = $this->user($request);
        abort_unless($review->isActive(), 422, 'This review is closed.');
        abort_if(ConflictCheck::conflicted($staff, $review->venture), 403, 'You have a conflict of interest with this venture. Another reviewer must handle it.');

        return $staff;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
