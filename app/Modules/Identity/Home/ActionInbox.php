<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Models\IdeaOffer;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * S36 One list of what is waiting for this person, for the role being viewed, most urgent first. It feeds the Inbox
 * tab, its count, and the "Do this now" card at the top of every home page. Each item links to where the action is
 * done. Read-only and cheap: a few counted queries, never more than LIMIT items.
 *
 * @phpstan-type Item array{key: string, title: string, detail: string, href: string, action: string, urgent: bool, at: string|null}
 */
final class ActionInbox
{
    public const LIMIT = 50;

    /** @return list<Item> */
    public static function for(User $user, ?string $role = null): array
    {
        $role ??= Home::roleFor($user);
        try {
            $items = match ($role) {
                'student', 'founder' => self::builder($user),
                'mentor' => self::mentor($user),
                'investor' => self::investor($user),
                'idea_buyer' => self::ideaBuyer($user),
                'service_provider' => self::provider($user),
                'admin', 'moderator' => self::staff(),
                default => [],
            };
        } catch (Throwable $e) {
            // The inbox must never break a page: it is a convenience over pages that still work on their own.
            report($e);
            $items = [];
        }
        usort($items, fn (array $a, array $b): int => [$b['urgent'], $a['at'] ?? ''] <=> [$a['urgent'], $b['at'] ?? '']);

        return array_slice($items, 0, self::LIMIT);
    }

    public static function count(User $user, ?string $role = null): int
    {
        return count(self::for($user, $role));
    }

    /**
     * The single most important item, for the home page's "Do this now" card.
     *
     * @return Item|null
     */
    public static function first(User $user, ?string $role = null): ?array
    {
        return self::for($user, $role)[0] ?? null;
    }

    /** @return list<Item> */
    private static function builder(User $user): array
    {
        $items = [];
        $teamIds = $user->teams()->pluck('teams.id');
        foreach (MentorshipRequest::with('mentor:id,name')->where('status', 'question')->whereIn('team_id', $teamIds)->latest('updated_at')->limit(10)->get() as $r) {
            $items[] = self::item('question-'.$r->id, $r->mentor->name.' asked you a question', (string) $r->question,
                '/mentors/applications/'.$r->id, 'Answer', true, $r->updated_at);
        }
        foreach (MoneyRequest::with('mentor:id,name', 'team:id,slug')->where('status', 'paid')->whereIn('team_id', $teamIds)->limit(10)->get() as $m) {
            $items[] = self::item('money-'.$m->id, $m->mentor->name.' says the money is paid',
                'Check it arrived, then confirm or report a problem.', '/teams/'.$m->team->slug, 'Confirm', true, $m->paid_at);
        }
        foreach (QuoteRequest::with('provider:id,business_name')->where('user_id', $user->id)->where('status', 'quoted')->limit(10)->get() as $q) {
            $items[] = self::item('quote-'.$q->id, 'Quote received from '.$q->provider->business_name, 'Compare it and accept or decline.', '/quotes', 'View quote', false, $q->quoted_at);
        }
        $ventures = FounderHome::ventures($user)->keyBy('id');
        // S38 Founders: investments waiting for the founders' signature, and milestones due soon or sent back.
        foreach (Commitment::with('user:id,name')->whereIn('venture_id', $ventures->keys())->where('status', 'signed')->limit(10)->get() as $c) {
            $v = $ventures[$c->venture_id];
            $items[] = self::item('countersign-'.$c->id, 'Countersign '.$c->user->name.'’s investment', 'R'.number_format((float) $c->amount, 0, '.', ' ').' in '.$v->name.'. It is final once you sign.',
                '/ventures/'.$v->slug.'/investors', 'Sign', true, $c->created_at);
        }
        $plans = MilestonePlan::whereIn('venture_id', $ventures->keys())->whereNotNull('published_at')->pluck('venture_id', 'id');
        $due = Milestone::whereIn('milestone_plan_id', $plans->keys())->where(fn ($q) => $q->where('status', 'rejected')
            ->orWhere(fn ($p) => $p->where('status', 'pending')->whereNotNull('due_on')->where('due_on', '<=', now()->addDays(14))))->limit(10)->get();
        foreach ($due as $ms) {
            $v = $ventures[$plans[$ms->milestone_plan_id]];
            $items[] = self::item('ms-'.$ms->id, $ms->status === 'rejected' ? 'Milestone sent back: '.$ms->title : 'Milestone due: '.$ms->title,
                $ms->status === 'rejected' ? 'Read the note, fix and send the evidence again.' : 'Send your evidence by '.$ms->due_on?->format('j M').'.',
                '/ventures/'.$v->slug.'/milestones', 'Send evidence', $ms->status === 'rejected' || ($ms->due_on !== null && $ms->due_on->isPast()), $ms->due_on);
        }
        foreach (InvestorQuestion::whereIn('venture_id', $ventures->keys())->whereNull('answered_at')->latest()->limit(10)->get() as $q) {
            $v = $ventures[$q->venture_id];
            $items[] = self::item('iq-'.$q->id, 'An investor asked about '.$v->name, 'Answer so they can decide.', '/ventures/'.$v->slug.'/investors', 'Answer', false, $q->created_at);
        }

        return $items;
    }

    /** @return list<Item> */
    private static function mentor(User $user): array
    {
        $items = [];
        foreach (MentorshipRequest::with('team:id,name')->where('mentor_id', $user->id)->where('status', 'open')->oldest()->limit(15)->get() as $r) {
            $answered = $r->answer !== null;
            $items[] = self::item('request-'.$r->id, $answered ? $r->team->name.' answered your question' : 'New application from '.$r->team->name,
                $answered ? (string) $r->answer : 'Accept, ask a question or decline.', '/mentor/inbox', 'Decide', true, $r->updated_at);
        }
        foreach (MoneyRequest::with('team:id,name,slug')->where('mentor_id', $user->id)->where('status', 'requested')->limit(10)->get() as $m) {
            $items[] = self::item('money-'.$m->id, $m->team->name.' asked for money', 'R'.number_format($m->amount, 0, '.', ' ').' with an invoice.',
                '/teams/'.$m->team->slug, 'Review', true, $m->created_at);
        }
        foreach (Milestone::with('plan.venture:id,name')->where('mentor_id', $user->id)->where('status', 'submitted')->whereNull('recommended_at')->limit(10)->get() as $ms) {
            $items[] = self::item('milestone-'.$ms->id, 'Milestone to review: '.$ms->title, $ms->plan->venture->name.' sent evidence.', '/mentor/milestones', 'Review', false, $ms->submitted_at);
        }

        return $items;
    }

    /** @return list<Item> */
    private static function investor(User $user): array
    {
        return Commitment::with('venture:id,name')->where('user_id', $user->id)->where('status', 'awaiting_signature')->limit(15)->get()
            ->map(fn (Commitment $c): array => self::item('commit-'.$c->id, 'Sign your commitment to '.($c->venture->name ?? 'a venture'),
                'It is not final until you sign.', '/investor', 'Read and sign', true, $c->created_at))->all();
    }

    /** @return list<Item> */
    private static function ideaBuyer(User $user): array
    {
        return IdeaOffer::where('buyer_id', $user->id)->where('status', 'open')->where('waiting_on', $user->id)->limit(15)->get()
            ->map(fn (IdeaOffer $o): array => self::item('offer-'.$o->id, 'An inventor replied to your offer', 'Accept, counter or withdraw.',
                '/idea-bank/deals', 'Reply', true, $o->updated_at))->all();
    }

    /** @return list<Item> */
    private static function provider(User $user): array
    {
        return QuoteRequest::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->where('status', 'requested')->limit(15)->get()
            ->map(fn (QuoteRequest $q): array => self::item('quote-'.$q->id, 'Quote requested', 'Send a price so the founder can compare.',
                '/provider#leads', 'Write quote', true, $q->created_at))->all();
    }

    /** @return list<Item> */
    private static function staff(): array
    {
        $items = [];
        $cases = SafeguardingCase::whereNull('resolved_at')->count();
        if ($cases > 0) {
            $items[] = self::item('cases', $cases.' safeguarding '.($cases === 1 ? 'case' : 'cases').' open', 'Children and young people first.', '/admin/cases', 'Open cases', true, null);
        }
        $checks = MemberCheck::where('status', MemberCheck::SUBMITTED);
        $n = (clone $checks)->count();
        if ($n > 0) {
            $oldest = $checks->min('submitted_at');
            $items[] = self::item('verifications', $n.' '.($n === 1 ? 'verification' : 'verifications').' waiting',
                $oldest ? 'Oldest sent '.Carbon::parse($oldest)->diffForHumans().'.' : 'Members are waiting to use the platform.', '/admin/verifications', 'Open the queue', true, $oldest ? (string) $oldest : null);
        }
        // QA 23 Dec: mentor forms sent after the member was already verified wait under Mentors.
        $forms = MentorApplication::where('status', MentorApplication::SUBMITTED)->whereHas('user', fn ($q) => $q->whereNotNull('verified_at'))->count();
        if ($forms > 0) {
            $items[] = self::item('mentor-forms', $forms.' mentor '.($forms === 1 ? 'form' : 'forms').' waiting', 'From members already verified.', '/admin/mentors', 'Review', true, null);
        }
        $reports = ContentReport::where('status', 'open')->count();
        if ($reports > 0) {
            $items[] = self::item('reports', $reports.' '.($reports === 1 ? 'report' : 'reports').' to moderate', 'Content people flagged.', '/admin/moderation', 'Review', false, null);
        }

        return $items;
    }

    /** @return Item */
    private static function item(string $key, string $title, string $detail, string $href, string $action, bool $urgent, mixed $at): array
    {
        return ['key' => $key, 'title' => $title, 'detail' => mb_strimwidth($detail, 0, 220, '…'), 'href' => $href, 'action' => $action, 'urgent' => $urgent,
            'at' => $at instanceof \DateTimeInterface ? $at->format(DATE_ATOM) : (is_string($at) ? $at : null)];
    }
}
