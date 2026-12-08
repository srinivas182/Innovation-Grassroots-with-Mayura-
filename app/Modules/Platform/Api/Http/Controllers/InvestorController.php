<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Milestones\MilestoneVote;
use App\Modules\Investing\Milestones\MilestoneVotes;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Models\WatchlistItem;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * S16.3 The investor's home: the pitch feed, the portfolio with estimates, escrow payments with the
 * milestone tracker, votes confirmed with fingerprint or face, and the investor check. Committing,
 * signing and paying open the website through the secure hand-off.
 */
class InvestorController extends Controller
{
    public function feed(Request $request): JsonResponse
    {
        $user = $this->investor($request);
        $filters = $request->validate([
            'sector' => ['nullable', 'string', 'max:60'], 'stage' => ['nullable', Rule::enum(VentureStage::class)], 'province' => ['nullable', 'string', 'max:40'],
            'watching' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $watching = WatchlistItem::where('user_id', $user->id)->pluck('venture_id')->map(fn ($id): int => (int) $id)->values()->all();
        $page = PitchFeed::query($user, $filters)->paginate(20);

        return response()->json([
            'pitches' => collect($page->items())->map(fn (Venture $v): array => PitchFeed::card($v, $watching, InvestorAccess::profile($user)))->values(),
            'nextPage' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'options' => ['sectors' => ProfileWizardController::SECTORS, 'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases())],
        ]);
    }

    public function pitch(Request $request, string $slug): JsonResponse
    {
        $user = $this->investor($request);
        $venture = PitchFeed::listed()->where('slug', $slug)->with(['pitch', 'reviews' => fn ($r) => $r->where('status', 'approved')])->firstOrFail();
        /** @var Pitch $pitch */
        $pitch = $venture->pitch;

        return response()->json([
            ...PitchFeed::card($venture, [], InvestorAccess::profile($user)),
            'story' => $pitch->story, 'problem' => $pitch->problem, 'solution' => $pitch->solution, 'market' => $pitch->market,
            'businessModel' => $pitch->business_model, 'traction' => $pitch->traction, 'useOfFunds' => $pitch->use_of_funds ?? [],
            'milestones' => Milestones::present(Milestones::published($venture)),
            'syndicates' => Syndicate::with('lead:id,name')->where('venture_id', $venture->id)->where('status', 'open')->get()
                ->map(fn (Syndicate $s): array => ['slug' => $s->slug, 'name' => $s->name, 'lead' => $s->lead->name, 'carry' => $s->carry(), 'path' => '/syndicates/'.$s->slug])->values(),
            // Documents, the data room and committing are on the website.
            'paths' => ['pitch' => '/investor/pitches/'.$venture->slug, 'workspace' => '/investor/pitches/'.$venture->slug.'/workspace'],
            'checkNeeded' => ! InvestorProtection::ready($user),
        ]);
    }

    public function portfolio(Request $request): JsonResponse
    {
        $holdings = InvestorPortfolioController::holdings($this->investor($request));

        return response()->json(['holdings' => $holdings, 'invested' => array_sum(array_column($holdings, 'amount')),
            'estimate' => array_sum(array_map(fn (array $h): int => $h['estimate']['value'] ?? 0, $holdings))]);
    }

    public function payments(Request $request): JsonResponse
    {
        $user = $this->investor($request);
        $payments = EscrowPayment::with('commitment.venture:id,name', 'releases')->whereHas('commitment', fn ($q) => $q->where('user_id', $user->id))->latest('id')->get();

        return response()->json(['payments' => $payments->map(fn (EscrowPayment $p): array => [
            'reference' => $p->reference, 'venture' => $p->commitment->venture->name, 'amount' => $p->amount, 'status' => $p->status,
            'statusLabel' => EscrowPayment::STATUSES[$p->status] ?? $p->status, 'released' => $p->releasedAmount(), 'staged' => $p->milestone_plan_id !== null,
            'vote' => $this->openVote($p),
        ])->values()]);
    }

    public function payment(Request $request, string $reference): JsonResponse
    {
        $user = $this->investor($request);
        $p = EscrowPayment::with('commitment.venture:id,name', 'releases', 'partner')->where('reference', $reference)->firstOrFail();
        abort_unless($p->commitment->user_id === $user->id, 404);

        return response()->json([
            'reference' => $p->reference, 'venture' => $p->commitment->venture->name, 'amount' => $p->amount, 'status' => $p->status,
            'statusLabel' => EscrowPayment::STATUSES[$p->status] ?? $p->status, 'partner' => $p->partner->name, 'released' => $p->releasedAmount(),
            'paidOn' => $p->paid_at?->toDateString(), 'plan' => $p->milestone_plan_id === null ? null : Milestones::present(MilestonePlan::with('milestones')->find($p->milestone_plan_id)),
            'parts' => $p->releases->where('status', 'done')->where('kind', 'release')->mapWithKeys(fn (EscrowRelease $r): array => [(string) $r->milestone_id => $r->amount]),
            'vote' => $this->openVote($p),
            // Paying opens the partner's checkout on the website.
            'payPath' => $p->status === 'awaiting_payment' ? '/escrow/'.$p->reference : null,
        ]);
    }

    /** A vote on a missed milestone. The app confirms it with fingerprint or face before sending. */
    public function vote(Request $request, Milestone $milestone, MilestoneVotes $votes): JsonResponse
    {
        $user = $this->investor($request);
        $request->validate(['choice' => ['required', 'in:extend,refund'], 'confirmed' => ['accepted']], ['confirmed.accepted' => 'Confirm your vote with your fingerprint, face or phone passcode.']);
        $votes->vote($milestone, $user, (string) $request->input('choice'));
        /** @var DeviceToken $device */
        $device = $request->attributes->get('device');
        app(RecordAuditEvent::class)->handle('mobile.vote_confirmed', $milestone, [], ['device' => $device->id, 'platform' => $device->platform, 'choice' => $request->input('choice')]);

        return response()->json(['choice' => $request->input('choice')]);
    }

    public function check(Request $request): JsonResponse
    {
        $user = $this->investor($request, verified: false);
        $profile = InvestorProtection::profile($user);

        return response()->json([
            'categories' => InvestorProtection::CATEGORIES, 'reasons' => InvestorProtection::REASONS,
            'questions' => array_map(fn (array $q): array => ['prompt' => $q[0], 'options' => $q[1]], InvestorProtection::questions()),
            'saved' => ['category' => $profile?->investor_category, 'reasons' => $profile?->category_reasons ?? [], 'netWorth' => $profile?->net_worth,
                'passedOn' => $profile?->readiness_passed_at?->toDateString()],
            'warnAbove' => InvestorProtection::limit($user),
        ]);
    }

    public function submitCheck(Request $request): JsonResponse
    {
        $user = $this->investor($request, verified: false);
        $data = $request->validate(InvestorProtection::rules($request->input('category')), InvestorProtection::MESSAGES);
        [$passed, $results] = InvestorProtection::submit($user, $data);

        return response()->json(['passed' => $passed, 'results' => $results, 'warnAbove' => InvestorProtection::limit($user)], $passed ? 200 : 422);
    }

    /** @return array{milestoneId: int, position: int, title: string, closesOn: string|null, ballot: int, choice: string|null}|null */
    private function openVote(EscrowPayment $payment): ?array
    {
        $m = $payment->milestone_plan_id === null ? null : Milestone::where('milestone_plan_id', $payment->milestone_plan_id)->where('status', 'voting')->first();

        return $m === null ? null : [
            'milestoneId' => $m->id, 'position' => $m->position, 'title' => $m->title, 'closesOn' => $m->vote_closes_at?->toDateString(), 'ballot' => MilestoneVotes::ballot($m),
            'choice' => MilestoneVote::where(['milestone_id' => $m->id, 'user_id' => $payment->commitment->user_id, 'ballot' => MilestoneVotes::ballot($m)])->value('choice'),
        ];
    }

    private function investor(Request $request, bool $verified = true): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('investor'), 403, 'Only investors can do this.');
        if ($verified && ! InvestorAccess::isVerified($user)) {
            abort(response()->json(['message' => InvestorAccess::lockedReason($user) ?? 'Finish investor onboarding on the website first.', 'reason' => 'investor_not_ready', 'path' => '/investor'], 403));
        }

        return $user;
    }
}
