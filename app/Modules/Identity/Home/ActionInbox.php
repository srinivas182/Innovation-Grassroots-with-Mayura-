<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Mentorship\Support\MentorshipEvidence;
use App\Modules\Platform\Operations\OperationsOverview;
use App\Modules\Ventures\Models\IdeaOffer;
use Illuminate\Support\Facades\Cache;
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
                default => self::fromHome($user, $role),
            };
        } catch (Throwable $e) {
            // The inbox must never break a page: it is a convenience over pages that still work on their own.
            report($e);
            $items = [];
        }
        if (! in_array($role, ['admin', 'moderator'], true)) {
            usort($items, fn (array $a, array $b): int => [$b['urgent'], $a['at'] ?? ''] <=> [$a['urgent'], $b['at'] ?? '']);
        }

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
                'Check it arrived, then confirm or report a problem.', '/teams/'.$m->team->slug.'/workspace/money', 'Confirm', true, $m->paid_at);
        }
        // S41b Team plan: changes asked, milestones to sign as done, a plan to sign, and the person's own late tasks.
        $teams = Team::whereIn('id', $teamIds)->get(['id', 'slug', 'name'])->keyBy('id');
        foreach (PlanMilestone::whereIn('team_id', $teamIds)->where('status', '!=', 'done')
            ->where(fn ($q) => $q->whereNotNull('review_note')->orWhere(fn ($r) => $r->where('status', 'review')->whereNull('team_signed_at')))->limit(10)->get() as $pm) {
            $t = $teams[$pm->team_id];
            $items[] = $pm->review_note !== null
                ? self::item('plan-changes-'.$pm->id, 'Your mentor asked for changes: '.$pm->title, $pm->review_note, '/teams/'.$t->slug.'/workspace/plan/'.$pm->id, 'Open', true, $pm->updated_at)
                : self::item('plan-sign-'.$pm->id, 'Sign “'.$pm->title.'” as done', 'Every task is ticked. Sign it so your mentor can approve it.', '/teams/'.$t->slug.'/workspace/plan/'.$pm->id, 'Sign', false, $pm->updated_at);
        }
        foreach (Mentorship::with('team:id,slug,name')->whereIn('team_id', $teamIds)->where('status', 'active')->get() as $ms) {
            array_push($items, ...self::recordToSign($ms, 'team'));
        }
        foreach (TeamPlan::whereIn('team_id', $teamIds)->whereNull('team_signed_at')->get() as $tp) {
            if (PlanMilestone::where('team_id', $tp->team_id)->exists() && $teams[$tp->team_id]->activeMentorship() !== null) {
                $items[] = self::item('plan-'.$tp->team_id, 'Sign your team plan', 'You and your mentor both sign the plan to agree it.', '/teams/'.$teams[$tp->team_id]->slug.'/workspace/plan', 'Sign', false, $tp->updated_at);
            }
        }
        foreach (PlanTask::with('milestone:id,team_id')->where('owner_id', $user->id)->whereNull('done_at')->whereNotNull('due_on')->where('due_on', '<', today())->limit(10)->get() as $task) {
            $items[] = self::item('task-'.$task->id, 'Late: '.$task->title, 'It was due '.$task->due_on?->format('j M').'.', '/teams/'.$teams[$task->milestone->team_id]->slug.'/workspace/plan/'.$task->plan_milestone_id, 'Open', true, $task->due_on);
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
        // S41d Idea Bank: a buyer's offer or counter-offer waiting for the inventor.
        foreach (IdeaOffer::with('idea:id,title,owner_id')->whereHas('idea', fn ($q) => $q->where('owner_id', $user->id))->where('status', 'open')
            ->where('waiting_on', $user->id)->limit(10)->get() as $o) {
            $items[] = self::item('idea-offer-'.$o->id, 'Offer for “'.$o->idea->title.'”', 'R'.number_format($o->amount, 0, '.', ' ').'. Accept, counter or decline.',
                '/idea-offers/'.$o->id, 'Reply', true, $o->updated_at);
        }

        return $items;
    }

    /**
     * S42 Statements in a mentorship record waiting for this person's signature: one inbox item per mentorship.
     *
     * @return list<Item>
     */
    private static function recordToSign(Mentorship $ms, string $side): array
    {
        $waiting = array_filter(MentorshipEvidence::items($ms), fn (array $i): bool => $i['signable'] && ! ($i[$side]['current'] ?? false)
            && ($i['key'] === 'agreement' || $i['key'] < 'hours:'.now()->format('Y-m')));
        if ($waiting === []) {
            return [];
        }

        return [self::item('record-'.$ms->id, 'Sign your mentorship record: '.count($waiting).' '.(count($waiting) === 1 ? 'item' : 'items'),
            implode(', ', array_column($waiting, 'title')), '/teams/'.$ms->team->slug.'/workspace/record', 'Sign', false, $ms->started_at)];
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
                '/teams/'.$m->team->slug.'/workspace/money', 'Review', true, $m->created_at);
        }
        // S44 Invitations to mentor for a fund.
        foreach (MentorFundMentor::with('fund.organisation', 'fund.owner')->where('mentor_id', $user->id)->where('status', 'invited')->limit(5)->get() as $fm) {
            $items[] = self::item('fund-'.$fm->id, $fm->fund->funderName().' invites you to “'.$fm->fund->name.'”', 'Join or decline. Any stake you earn would be held by the funder.',
                '/funds', 'Decide', false, $fm->created_at);
        }
        // S41b Team plans waiting for the mentor: milestones signed as done, and plans to sign.
        foreach (Mentorship::with('team:id,slug,name')->where('mentor_id', $user->id)->where('status', 'active')->get() as $ms) {
            foreach (PlanMilestone::where('team_id', $ms->team_id)->where('status', 'review')->whereNotNull('team_signed_at')->whereNull('mentor_signed_at')->limit(10)->get() as $pm) {
                $items[] = self::item('plan-review-'.$pm->id, 'Milestone to approve: '.$pm->title, $ms->team->name.' signed it as done.', '/teams/'.$ms->team->slug.'/workspace/plan/'.$pm->id, 'Review', true, $pm->team_signed_at);
            }
            array_push($items, ...self::recordToSign($ms, 'mentor'));
            $tp = TeamPlan::where('team_id', $ms->team_id)->first();
            if ($tp !== null && $tp->mentor_signed_at === null && PlanMilestone::where('team_id', $ms->team_id)->exists()) {
                $items[] = self::item('plan-'.$ms->team_id, 'Sign '.$ms->team->name.'’s plan', 'Check the milestones and sign to agree the plan.', '/teams/'.$ms->team->slug.'/workspace/plan', 'Sign', false, $tp->updated_at);
            }
        }
        foreach (Milestone::with('plan.venture:id,name')->where('mentor_id', $user->id)->where('status', 'submitted')->whereNull('recommended_at')->limit(10)->get() as $ms) {
            $items[] = self::item('milestone-'.$ms->id, 'Milestone to review: '.$ms->title, $ms->plan->venture->name.' sent evidence.', '/mentor/milestones', 'Review', false, $ms->submitted_at);
        }

        return $items;
    }

    /** @return list<Item> */
    private static function investor(User $user): array
    {
        $items = Commitment::with('venture:id,name')->where('user_id', $user->id)->where('status', 'awaiting_signature')->limit(15)->get()
            ->map(fn (Commitment $c): array => self::item('commit-'.$c->id, 'Sign your commitment to '.($c->venture->name ?? 'a venture'),
                'It is not final until you sign.', '/investor', 'Read and sign', true, $c->created_at))->all();
        // S41d Answers from founders in the last week, in the conversation on the deal page.
        foreach (InvestorQuestion::with('venture:id,name,slug')->where('user_id', $user->id)->whereNotNull('answered_at')->where('answered_at', '>=', now()->subWeek())
            ->latest('answered_at')->limit(10)->get() as $q) {
            $items[] = self::item('answer-'.$q->id, ($q->venture->name ?? 'The founders').' answered your question', mb_strimwidth((string) $q->answer, 0, 160, '…'),
                '/investor/pitches/'.($q->venture->slug ?? '').'/workspace', 'Read', false, $q->answered_at);
        }

        return $items;
    }

    /** @return list<Item> */
    private static function ideaBuyer(User $user): array
    {
        return IdeaOffer::where('buyer_id', $user->id)->where('status', 'open')->where('waiting_on', $user->id)->limit(15)->get()
            ->map(fn (IdeaOffer $o): array => self::item('offer-'.$o->id, 'An inventor replied to your offer', 'Accept, counter or withdraw.',
                '/idea-offers/'.$o->id, 'Reply', true, $o->updated_at))->all();
    }

    /** @return list<Item> */
    private static function provider(User $user): array
    {
        return QuoteRequest::with('user:id,name')->whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->where('status', 'requested')->limit(15)->get()
            ->map(fn (QuoteRequest $q): array => self::item('quote-'.$q->id, 'Quote requested by '.($q->user->name ?? 'a founder'),
                mb_strimwidth((string) $q->need, 0, 160, '…') ?: 'Send a price so the founder can compare.', '/provider#leads', 'Write quote', true, $q->created_at))->all();
    }

    /**
     * S39 HQ: every operations queue item, safeguarding first, then past target. Shared by all staff and cached for
     * 30 seconds, since the menu count asks on every page.
     *
     * @return list<Item>
     */
    private static function staff(): array
    {
        $items = Cache::remember('inbox:staff', 30, function (): array {
            $out = [];
            foreach (OperationsOverview::build()['attention'] as $i) {
                $out[] = self::item('op-'.md5($i['url'].$i['title']), $i['title'],
                    $i['queueLabel'].($i['overdue'] ? ' · past its target' : ' · due in '.self::within((int) $i['dueInHours'])), $i['url'],
                    $i['safeguarding'] ? 'Open case' : 'Open', $i['safeguarding'] || $i['overdue'], now()->subHours((int) $i['ageHours']));
            }

            return $out;
        });
        // QA 23 Dec: mentor forms sent after the member was already verified wait under Mentors.
        $forms = MentorApplication::where('status', MentorApplication::SUBMITTED)->whereHas('user', fn ($q) => $q->whereNotNull('verified_at'))->count();
        if ($forms > 0) {
            $items[] = self::item('mentor-forms', $forms.' mentor '.($forms === 1 ? 'form' : 'forms').' waiting', 'From members already verified.', '/admin/mentors', 'Review', true, null);
        }
        // Safeguarding first, whatever its age.
        usort($items, fn (array $a, array $b): int => (str_contains($b['action'], 'case') <=> str_contains($a['action'], 'case')));

        return $items;
    }

    /**
     * S39 Organisations, campus ambassadors, guardians: the "needs your attention" list their home already builds,
     * as inbox items, cached for 30 seconds per person and role.
     *
     * @return list<Item>
     */
    private static function fromHome(User $user, string $role): array
    {
        return Cache::remember('inbox:home:'.$user->id.':'.$role, 30, fn (): array => array_values(array_map(
            fn (array $a): array => self::item('home-'.md5($a['href'].$a['title']), $a['title'], (string) ($a['text'] ?? ''), (string) $a['href'],
                'See details', ($a['tone'] ?? '') === 'red', null),
            array_filter((array) (Home::build($user)['attention'] ?? []), fn (array $a): bool => ! empty($a['href'])),
        )));
    }

    /** "5 h" up to two days, then "30 days". */
    private static function within(int $hours): string
    {
        return $hours < 48 ? max(1, $hours).' h' : intdiv($hours, 24).' days';
    }

    /** @return Item */
    private static function item(string $key, string $title, string $detail, string $href, string $action, bool $urgent, mixed $at): array
    {
        return ['key' => $key, 'title' => $title, 'detail' => mb_strimwidth($detail, 0, 220, '…'), 'href' => $href, 'action' => $action, 'urgent' => $urgent,
            'at' => $at instanceof \DateTimeInterface ? $at->format(DATE_ATOM) : (is_string($at) ? $at : null)];
    }
}
