<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestoneReviews;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Milestones\MilestoneVotes;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S15.2 One milestone's review, for the founders, the venture's mentor and our team; and the staff queue. */
class MilestoneReviewController extends Controller
{
    public function __construct(private readonly MilestoneReviews $reviews) {}

    public function show(Request $request, Milestone $milestone): Response
    {
        $user = $this->user($request);
        $role = $this->role($user, $milestone);
        $venture = $milestone->plan->venture;
        $names = User::whereIn('id', array_filter([$milestone->mentor_id, $milestone->decided_by, $milestone->appeal_decided_by]))->pluck('name', 'id');
        $payments = EscrowPayment::where('milestone_plan_id', $milestone->milestone_plan_id)->whereNotIn('status', ['setup_failed', 'awaiting_payment', 'cancelled'])->get();

        return Inertia::render('investing/milestone-review', [
            'role' => $role,
            // S41d Evidence, the mentor's view and the decision as one conversation with a stage bar.
            'conversation' => Conversations::milestone($milestone, $role),
            'venture' => ['name' => $venture->name, 'slug' => $venture->slug],
            'plan' => Milestones::present($milestone->plan->load('milestones')),
            'milestone' => [
                'id' => $milestone->id, 'position' => $milestone->position, 'title' => $milestone->title, 'evidenceRequired' => $milestone->evidence_required,
                'percent' => (float) $milestone->percent, 'dueOn' => $milestone->due_on?->format('j M Y'), 'status' => $milestone->status,
                'statusLabel' => Milestone::STATUSES[$milestone->status] ?? $milestone->status,
                'evidence' => $milestone->evidence_text, 'file' => $milestone->evidence_document_id !== null, 'summary' => $milestone->evidence_summary,
                'submittedAt' => $milestone->submitted_at?->format('j M Y'),
                'mentor' => $names[$milestone->mentor_id] ?? null, 'mentorRecommends' => $milestone->mentor_recommends, 'mentorNote' => $milestone->mentor_note,
                'decidedBy' => $names[$milestone->decided_by] ?? null, 'decisionNote' => $milestone->decision_note, 'decidedAt' => $milestone->decided_at?->format('j M Y'),
                'appealReason' => $milestone->appeal_reason, 'appealed' => $milestone->appealed_at !== null, 'appealDecidedBy' => $names[$milestone->appeal_decided_by] ?? null,
                'decideBy' => in_array($milestone->status, Milestone::UNDER_REVIEW, true) ? MilestoneReviews::decideBy($milestone)->format('j M Y') : null,
                'overdue' => in_array($milestone->status, Milestone::UNDER_REVIEW, true) && now()->gt(MilestoneReviews::decideBy($milestone)),
                'inEscrow' => (int) $payments->sum(fn (EscrowPayment $p): int => $p->amount) - (int) $payments->sum(fn (EscrowPayment $p): int => $p->releasedAmount()),
                'releases' => (int) round($payments->sum(fn (EscrowPayment $p): int => $milestone->shareOf($p->amount))),
            ],
            'canDecide' => $role === 'staff' && in_array($milestone->status, Milestone::UNDER_REVIEW, true)
                && ($milestone->status !== 'appealed' || $milestone->decided_by !== $user->id),
        ]);
    }

    public function submit(Request $request, Milestone $milestone): RedirectResponse
    {
        Gate::authorize('update', $milestone->plan->venture);
        $data = $request->validate([
            'evidence' => ['required', 'string', 'min:20', 'max:5000'],
            'file' => ['nullable', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,xlsx,docx,csv'],
        ], ['evidence.min' => 'Describe what was achieved and how the evidence shows it.']);
        $this->reviews->submit($milestone, $this->user($request), $data['evidence'], $request->file('file'));

        return back()->with('status', 'milestone-submitted');
    }

    public function recommend(Request $request, Milestone $milestone): RedirectResponse
    {
        $data = $request->validate(['recommends' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:2000']]);
        $this->reviews->recommend($milestone, $this->user($request), (bool) $data['recommends'], $data['note']);

        return back()->with('status', 'milestone-recommended');
    }

    public function decide(Request $request, Milestone $milestone): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->reviews->decide($milestone, $this->user($request), (bool) $data['approve'], (string) ($data['note'] ?? ''));

        return back()->with('status', 'milestone-decided');
    }

    public function appeal(Request $request, Milestone $milestone): RedirectResponse
    {
        Gate::authorize('update', $milestone->plan->venture);
        $data = $request->validate(['reason' => ['required', 'string', 'min:20', 'max:3000']]);
        $this->reviews->appeal($milestone, $this->user($request), $data['reason']);

        return back()->with('status', 'milestone-appealed');
    }

    /** S15.3 An investor's vote on a missed milestone. */
    public function vote(Request $request, Milestone $milestone): RedirectResponse
    {
        $data = $request->validate(['choice' => ['required', 'in:extend,refund']]);
        app(MilestoneVotes::class)->vote($milestone, $this->user($request), $data['choice']);

        return back()->with('status', 'milestone-voted');
    }

    public function evidence(Request $request, Milestone $milestone): StreamedResponse
    {
        $this->role($this->user($request), $milestone);
        $document = Document::findOrFail($milestone->evidence_document_id);

        return app(DocumentStorage::class)->download($document, $this->user($request));
    }

    /** The staff queue: milestones waiting for a decision, the most overdue first. */
    public function admin(): Response
    {
        Gate::authorize('staff');
        $waiting = Milestone::with('plan.venture')->whereIn('status', Milestone::UNDER_REVIEW)->get()
            ->sortBy(fn (Milestone $m): int => MilestoneReviews::decideBy($m)->getTimestamp())->values();

        return Inertia::render('admin/milestones', [
            'waiting' => $waiting->map(fn (Milestone $m): array => [
                'id' => $m->id, 'venture' => $m->plan->venture->name, 'position' => $m->position, 'title' => $m->title, 'percent' => (float) $m->percent,
                'status' => $m->status, 'statusLabel' => Milestone::STATUSES[$m->status], 'mentorRecommends' => $m->mentor_recommends,
                'decideBy' => MilestoneReviews::decideBy($m)->format('j M Y'), 'overdue' => now()->gt(MilestoneReviews::decideBy($m)),
            ])->all(),
            'recent' => Milestone::with('plan.venture')->whereNotNull('decided_at')->where('position', '>', 1)->latest('decided_at')->limit(20)->get()->map(fn (Milestone $m): array => [
                'id' => $m->id, 'venture' => $m->plan->venture->name, 'position' => $m->position, 'title' => $m->title, 'statusLabel' => Milestone::STATUSES[$m->status],
                'decidedAt' => $m->decided_at?->format('j M Y'),
            ])->all(),
        ]);
    }

    /** founder, mentor or staff; anyone else may not see the evidence. */
    private function role(User $user, Milestone $milestone): string
    {
        return match (true) {
            Gate::forUser($user)->allows('update', $milestone->plan->venture) => 'founder',
            $milestone->mentor_id === $user->id => 'mentor',
            Gate::forUser($user)->allows('staff') => 'staff',
            default => abort(403),
        };
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
