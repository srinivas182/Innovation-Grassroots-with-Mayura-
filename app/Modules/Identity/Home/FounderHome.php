<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorMeeting;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\Models\WatchlistItem;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Models\NdaAcceptance;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\DataRoomChecklist;
use App\Support\Labels;
use Illuminate\Support\Collection;

/** S21.2 Founder home: the journey from idea to funded, the venture's numbers, the raise and the week's work. */
final class FounderHome
{
    private const RANK = ['raise' => 4, 'pilot' => 3, 'prototype' => 2, 'idea' => 1];

    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $ventures = self::ventures($user);
        $venture = self::primary($ventures);
        if ($venture === null) {
            return self::noVenture($user);
        }

        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $updates = VentureUpdate::where('venture_id', $venture->id)->whereNotNull('submitted_at')->orderBy('period')->get();
        $latest = $updates->last();
        $previous = $updates->count() > 1 ? $updates[$updates->count() - 2] : null;
        $commitments = Commitment::where('venture_id', $venture->id)->where('status', '!=', 'withdrawn')->get();
        $round = FundingRound::where('venture_id', $venture->id)->latest('id')->first();
        $target = (int) ($pitch->amount ?? 0);
        $raised = (int) $commitments->sum('amount');
        $decisions = InvestorDecision::latestFor($venture->id);
        $unanswered = InvestorQuestion::where('venture_id', $venture->id)->whereNull('answered_at')->count();
        $meetings = InvestorMeeting::where('venture_id', $venture->id)->whereNull('scheduled_at')->whereNotIn('status', ['declined', 'cancelled'])->count();
        $base = '/ventures/'.$venture->slug;
        $journey = self::journey($venture, $pitch, $round);
        $now = collect($journey)->search(fn (array $s): bool => $s['state'] === 'now');
        $mentorship = $venture->team_id ? Mentorship::with('mentor:id,name')->where('team_id', $venture->team_id)->where('status', 'active')->first() : null;
        $lastPeriod = $latest?->period;
        $updateDue = $lastPeriod === null || $lastPeriod->lt(now()->subMonthNoOverflow()->startOfMonth());

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'title' => $venture->name, 'initials' => Home::initials($venture->name), 'tone' => Home::tone($venture->name),
                'subtitle' => trim(($venture->tagline ?? '').' · '.Labels::of($venture->sector).' · '.Labels::of($venture->province), ' ·'),
                'badges' => [self::status($venture, $pitch)],
                'actions' => [Home::action('Preview listing', $base.'/preview', true), Home::action('Edit pitch', $base.'/pitch')],
                'switcher' => $ventures->count() > 1 ? $ventures->map(fn (Venture $v): array => ['name' => $v->name, 'href' => '/ventures/'.$v->slug.'/pitch'])->values()->all() : null,
            ],
            'next' => self::next($venture, $pitch, $unanswered, $meetings, $updateDue, $base),
            'kpis' => [
                Home::kpi('Revenue'.($latest ? ' ('.$latest->period->format('M').')' : ''), $latest ? Home::rand($latest->revenue) : '–', 'coin', 'green',
                    $latest ? null : 'Send a monthly update to track it', ['trend' => $updates->take(-8)->pluck('revenue')->map(fn ($v): float => (float) $v)->values()->all(),
                        'delta' => $previous && $previous->revenue > 0 ? ['text' => self::pct($latest->revenue, $previous->revenue).' vs '.$previous->period->format('M'), 'up' => $latest->revenue >= $previous->revenue] : null]),
                Home::kpi('Paying customers', $latest ? (string) (int) $latest->customers : '–', 'users', 'blue',
                    $previous ? (($d = (int) $latest->customers - (int) $previous->customers) >= 0 ? '+' : '').$d.' since last update' : null,
                    ['trend' => $updates->take(-8)->pluck('customers')->map(fn ($v): float => (float) $v)->values()->all()]),
                Home::kpi('Jobs created', $latest ? (string) (int) $latest->jobs : '–', 'brief', 'amber', $latest ? 'Reported in your '.$latest->period->format('F').' update' : null),
                Home::kpi('Cash in the bank', $latest ? Home::rand($latest->cash) : '–', 'clock', 'violet',
                    $target > 0 ? 'Raising '.Home::rand($target).' to grow' : null),
            ],
            'rows' => [
                ['panels' => [['type' => 'journey', 'title' => 'Your journey', 'subtitle' => 'From idea to funded. You are on step '.(($now === false ? 6 : $now) + 1).' of 7.',
                    'link' => ['label' => 'What each step needs', 'href' => '/learn'], 'steps' => $journey]]],
                ['widths' => [1.1, 1], 'panels' => [
                    ['type' => 'raise', 'title' => 'Your raise', 'subtitle' => $pitch ? ($pitch->deal_type?->label() ?? 'Raise').' · escrow held by the licensed partner' : 'Write your pitch to start raising',
                        'pct' => $target > 0 ? min(100, (int) round($raised / $target * 100)) : 0, 'value' => Home::rand($raised), 'sub' => 'committed of '.Home::rand($target),
                        'stats' => [['value' => (string) $commitments->count(), 'label' => 'commitments'], ['value' => Home::rand($commitments->where('status', 'closed')->sum('amount')), 'label' => 'in the closed round'],
                            ['value' => (string) $unanswered, 'label' => ($unanswered === 1 ? 'question waiting' : 'questions waiting')]],
                        'chip' => $round?->verified_at ? ['text' => 'Round verified', 'tone' => 'green'] : ($pitch?->status === 'listed' ? ['text' => 'Listed', 'tone' => 'blue'] : null),
                        'link' => ['label' => 'Investors', 'href' => $base.'/investors']],
                    ['type' => 'funnel', 'title' => 'Investor interest', 'link' => ['label' => 'Investors', 'href' => $base.'/investors'], 'rows' => [
                        ['label' => 'Opened the pitch', 'value' => PitchLinkAnswer::where('venture_id', $venture->id)->count(), 'tone' => 'slate'],
                        ['label' => 'Signed your NDA', 'value' => NdaAcceptance::where('venture_id', $venture->id)->distinct()->count('user_id'), 'tone' => 'blue'],
                        ['label' => 'Watchlist', 'value' => WatchlistItem::where('venture_id', $venture->id)->count(), 'tone' => 'violet'],
                        ['label' => 'Interested', 'value' => count(array_filter($decisions, fn (string $d): bool => in_array($d, ['interested', 'invest'], true))), 'tone' => 'teal'],
                        ['label' => 'Want to invest', 'value' => count(array_filter($decisions, fn (string $d): bool => $d === 'invest')), 'tone' => 'green'],
                        ['label' => 'Committed', 'value' => $commitments->count(), 'tone' => 'green'],
                    ], 'empty' => $pitch?->status === 'listed' ? null : 'Investors see your pitch once your mentor approves it and our team lists it.'],
                ]],
                ['panels' => [
                    ['type' => 'tasks', 'title' => 'Getting investor-ready', 'items' => self::tasks($venture, $pitch, $unanswered, $updateDue, $base)],
                    ['type' => 'list', 'title' => 'Your support team', 'link' => ['label' => 'Find a mentor', 'href' => '/mentors'], 'items' => self::support($user, $venture, $mentorship),
                        'empty' => 'No mentor yet. Mentors choose the teams they guide: apply to one who fits.'],
                ]],
            ],
            'attention' => self::attention($venture, $unanswered, $meetings, $updateDue, $base),
        ];
    }

    /**
     * The venture the home and the menu are about: the most advanced one.
     *
     * @param  Collection<int, Venture>  $ventures
     */
    public static function primary(Collection $ventures): ?Venture
    {
        return $ventures->sortByDesc(fn (Venture $v): int => self::RANK[$v->stage->value] * 10 + ($v->listed_at !== null ? 1 : 0))->first();
    }

    /** @return Collection<int, Venture> */
    public static function ventures(User $user): Collection
    {
        return Venture::query()->where(fn ($q) => $q->where('created_by', $user->id)
            ->orWhereHas('people', fn ($p) => $p->where('user_id', $user->id)->where('is_founder', true))
            ->orWhereHas('team.members', fn ($m) => $m->where('users.id', $user->id)))->latest('updated_at')->get();
    }

    /** @return list<array{label: string, sub: string, state: string}> */
    private static function journey(Venture $venture, ?Pitch $pitch, ?FundingRound $round): array
    {
        $members = $venture->team_id ? Team::find($venture->team_id)?->members()->count() ?? 0 : 0;
        $proto = PrototypeEvidence::where('venture_id', $venture->id)->orderByDesc('level')->first();
        $rank = self::RANK[$venture->stage->value];
        $pilot = Pilot::where('venture_id', $venture->id)->whereIn('status', ['running', 'completed'])->first();
        $done = [
            ['Idea', 'Registered '.$venture->created_at?->format('M j'), true],
            ['Team', $members > 0 ? $members.' '.($members === 1 ? 'member' : 'members') : 'Invite your team', $members > 1 || $venture->team_id !== null],
            ['Prototype', $proto ? 'Level '.$proto->level.($proto->verified_at ? ' verified' : ' (checking)') : 'Show it working', $proto?->verified_at !== null || $rank >= 3],
            ['Pilot', $pilot ? ($pilot->status === 'completed' ? 'Pilot done' : 'Pilot running') : ($rank >= 3 ? 'Tested with customers' : 'Test with real customers'), $pilot !== null || $rank >= 3],
            ['Mentor approval', $pitch?->mentor_approved_at ? 'Approved '.$pitch->mentor_approved_at->format('M j') : 'Your mentor says ready', $pitch?->mentor_approved_at !== null],
            ['Raise', $pitch?->status === 'listed' ? 'Listed for investors' : 'Pitch to investors', $round?->verified_at !== null],
            ['Funded', $round?->verified_at ? Home::rand($round->total_raised).' raised' : 'Round verified', $round?->verified_at !== null],
        ];
        $steps = [];
        $current = false;
        foreach ($done as [$label, $sub, $isDone]) {
            $state = $isDone && ! $current ? 'done' : (! $current ? 'now' : 'todo');
            if ($state === 'now') {
                $current = true;
            }
            $steps[] = ['label' => $label, 'sub' => $sub, 'state' => $state];
        }

        return $steps;
    }

    /** @return array<string, mixed> */
    private static function next(Venture $venture, ?Pitch $pitch, int $unanswered, int $meetings, bool $updateDue, string $base): array
    {
        return match (true) {
            $unanswered > 0 => ['label' => 'Your next step', 'title' => 'Answer '.$unanswered.' investor '.($unanswered === 1 ? 'question' : 'questions'),
                'text' => 'Quick answers build trust. Shared answers help every investor looking at '.$venture->name.'.',
                'actions' => [Home::action('Answer questions', $base.'/investors', true), Home::action('Preview pitch', $base.'/preview')]],
            $meetings > 0 => ['label' => 'Your next step', 'title' => $meetings.' '.($meetings === 1 ? 'investor wants' : 'investors want').' to meet', 'text' => 'Pick one of the times they suggested.',
                'actions' => [Home::action('Choose a time', $base.'/investors', true)]],
            $pitch === null => ['label' => 'Your next step', 'title' => 'Write your pitch', 'text' => 'Story, traction and the deal: investors read it before anything else.',
                'actions' => [Home::action('Write pitch', $base.'/pitch', true)]],
            $pitch->mentor_approved_at === null => ['label' => 'Your next step', 'title' => 'Ask your mentor to approve your pitch',
                'text' => 'Investors only see ventures whose mentor says they are ready.', 'actions' => [Home::action('Request approval', $base.'/approval', true)]],
            $updateDue => ['label' => 'Your next step', 'title' => 'Send this month’s update', 'text' => 'Revenue, customers, jobs and cash. Investors see your streak.',
                'actions' => [Home::action('Send update', $base.'/updates', true)]],
            default => ['label' => 'Your next step', 'title' => 'Share your pitch', 'text' => 'Invite investors you know; every view and question shows up here.',
                'actions' => [Home::action('Preview pitch', $base.'/preview', true), Home::action('Data room', $base.'/data-room')]],
        };
    }

    /** @return list<array{text: string, done: bool, href: string}> */
    private static function tasks(Venture $venture, ?Pitch $pitch, int $unanswered, bool $updateDue, string $base): array
    {
        return [
            ['text' => 'Write the pitch: story, traction and the deal', 'done' => $pitch !== null, 'href' => $base.'/pitch'],
            // QA E2E-23 Done only when the data room's required documents are all there, the same count founders and investors see.
            ['text' => ($dr = DataRoomChecklist::progress($venture))['done'] >= $dr['total'] ? 'Upload documents to the data room'
                : 'Upload documents to the data room ('.$dr['done'].' of '.$dr['total'].' required)', 'done' => $dr['total'] > 0 && $dr['done'] >= $dr['total'], 'href' => $base.'/data-room'],
            ['text' => 'Get your mentor’s approval', 'done' => $pitch?->mentor_approved_at !== null, 'href' => $base.'/approval'],
            ['text' => 'Send the monthly update', 'done' => ! $updateDue, 'href' => $base.'/updates'],
            ['text' => $unanswered > 0 ? 'Answer '.$unanswered.' investor '.($unanswered === 1 ? 'question' : 'questions') : 'Answer investor questions', 'done' => $unanswered === 0, 'href' => $base.'/investors'],
            ['text' => 'Complete the supplier pack for corporate buyers', 'done' => false, 'href' => $base.'/supplier'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function support(User $user, Venture $venture, ?Mentorship $mentorship): array
    {
        $items = [];
        if ($mentorship !== null) {
            $meeting = Meeting::where('team_id', $venture->team_id)->where('starts_at', '>', now())->orderBy('starts_at')->first();
            $items[] = Home::item('star', 'green', $mentorship->mentor->name.' · mentor', $meeting ? 'Next session '.$meeting->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i') : 'Since '.$mentorship->started_at->format('M Y'),
                null, MentorProfile::urlForUser($mentorship->mentor_id));
        }
        foreach (QuoteRequest::with('provider:id,business_name,slug')->where('user_id', $user->id)->latest('id')->limit(2)->get() as $q) {
            $items[] = Home::item('pen', 'amber', $q->provider->business_name ?? 'Service provider', ucfirst(str_replace('_', ' ', $q->status)).($q->amount ? ' · '.Home::rand($q->amount) : ''), null, '/quotes');
        }
        foreach (Pilot::with('organisation:id,name')->where('venture_id', $venture->id)->latest('id')->limit(2)->get() as $p) {
            $items[] = Home::item('target', 'violet', 'Pilot: '.$p->title, ($p->organisation->name ?? '').' · '.ucfirst($p->status), null, '/pilots/'.$p->id);
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function attention(Venture $venture, int $unanswered, int $meetings, bool $updateDue, string $base): array
    {
        $items = [];
        if ($unanswered > 0) {
            $items[] = Home::item('msg', 'red', $unanswered.' investor '.($unanswered === 1 ? 'question' : 'questions').' waiting', 'Answer within 48 hours', null, $base.'/investors');
        }
        if ($meetings > 0) {
            $items[] = Home::item('calendar', 'amber', $meetings.' meeting '.($meetings === 1 ? 'request' : 'requests'), 'Choose one of the proposed times', null, $base.'/investors');
        }
        foreach (Commitment::with('user:id,name')->where('venture_id', $venture->id)->where('status', 'signed')->get() as $c) {
            $items[] = Home::item('pen', 'red', 'Countersign '.$c->user->name.'’s '.Home::rand($c->amount), 'Waiting for the founders', null, $base.'/investors');
        }
        if ($updateDue) {
            $items[] = Home::item('chart', 'blue', 'Monthly update due', 'Investors and your mentor see your update streak', null, $base.'/updates');
        }

        return array_slice($items, 0, 5);
    }

    private static function status(Venture $venture, ?Pitch $pitch): string
    {
        return match (true) {
            $pitch?->status === 'listed' && $venture->stage === VentureStage::Raise => 'Raising',
            $pitch?->status === 'listed' => 'Listed',
            default => ucfirst($venture->stage->value),
        };
    }

    private static function pct(float|int|null $now, float|int|null $before): string
    {
        $p = $before ? round(((float) $now - (float) $before) / (float) $before * 100) : 0;

        return ($p >= 0 ? '+' : '').$p.'%';
    }

    /** @return array<string, mixed> */
    private static function noVenture(User $user): array
    {
        $team = Team::whereHas('members', fn ($q) => $q->where('users.id', $user->id))->first();

        return [
            'hero' => ['greeting' => Home::greeting($user), 'subtitle' => 'Register your venture to track your journey from idea to funded.', 'badges' => [],
                'actions' => [Home::action('Register venture', '/ventures/create', true), Home::action('Find a mentor', '/mentors')]],
            'next' => ['label' => 'Your next step', 'title' => $team ? 'Register '.$team->name.'’s venture' : 'Create your team, then register your venture',
                'text' => 'Three steps: company, people and documents. It stays private until you choose to pitch.',
                'actions' => [Home::action($team ? 'Register venture' : 'Create team', $team ? '/ventures/create' : '/teams', true)]],
            'kpis' => [
                Home::kpi('Ventures', '0', 'rocket', 'green', 'Register your first'),
                Home::kpi('Team', $team ? (string) $team->members()->count() : '0', 'users', 'blue', $team->name ?? 'Work alone or with up to 7 others'),
                Home::kpi('Mentor', '–', 'star', 'violet', 'Mentors choose the teams they guide'),
                Home::kpi('Smallest raise', 'R1 000', 'coin', 'amber', 'Per investor, through escrow'),
            ],
            'rows' => [['panels' => [['type' => 'journey', 'title' => 'Your journey', 'subtitle' => 'From idea to funded. You are on step 1 of 7.', 'steps' => array_map(
                fn (array $s, int $i): array => ['label' => $s[0], 'sub' => $s[1], 'state' => $i === 0 ? 'now' : 'todo'],
                [['Idea', 'Register it'], ['Team', 'Invite people'], ['Prototype', 'Show it working'], ['Pilot', 'Real customers'], ['Mentor approval', 'Ready to pitch'], ['Raise', 'Pitch investors'], ['Funded', 'Round verified']],
                range(0, 6))]]]],
            'attention' => [],
        ];
    }
}
