<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\OrganisationJoinRequest;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Support\Licences;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Support\OrganisationMentorStats;
use App\Support\Labels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S21.3 Home for support organisations (programmes, cohorts, mentors, events) and for corporates and
 * municipalities (challenges, pilots, ESD spend). Both start from the organisation the person administers.
 */
final class OrganisationHome
{
    /** @return array<string, mixed> */
    public static function build(User $user, bool $corporate): array
    {
        $orgs = Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->get();
        /** @var Organisation|null $org */
        $org = self::pick($orgs, $corporate);
        if ($org === null) {
            return self::none($user, $corporate);
        }
        $base = '/organisations/'.$org->slug;
        $cohortIds = Cohort::whereIn('programme_id', $org->programmes()->select('id'))->pluck('id');
        $participants = CohortParticipant::whereIn('cohort_id', $cohortIds)->get(['id', 'cohort_id', 'user_id', 'status', 'joined_at', 'created_at']);
        $teamIds = DB::table('cohort_teams')->whereIn('cohort_id', $cohortIds)->pluck('team_id');
        $mentored = Mentorship::whereIn('team_id', $teamIds)->where('status', 'active')->distinct()->count('team_id');
        $licence = Licences::get((string) $org->licence);
        $mentorIds = OrganisationMentor::where('organisation_id', $org->id)->where('status', OrganisationMentor::ACTIVE)->pluck('mentor_id');
        // QA GE-009 The same rule as the Mentors page: a mentor with teams and no completed session in 21 days needs attention.
        $flagged = array_values(array_filter(OrganisationMentorStats::rows($org), fn (array $r): bool => ($r['alerts'] ?? []) !== []));
        $quiet = count($flagged);
        $events = Event::where('organisation_id', $org->id)->where('starts_at', '>', now())->orderBy('starts_at')->limit(3)->get();

        $common = [
            'hero' => [
                'greeting' => Home::greeting($user), 'title' => $org->name, 'initials' => Home::initials($org->name), 'tone' => Home::tone($org->name),
                'subtitle' => $org->type->label().' · '.Labels::of($org->province),
                'badges' => [$org->verified_at ? 'Verified' : 'Waiting for verification', $licence['label'].' licence'],
                'actions' => [Home::action('Organisation dashboard', $base, true), Home::action('Public page', '/o/'.$org->slug)],
            ],
        ];

        if ($corporate) {
            return $common + self::corporate($org, $base, $events);
        }
        $home = $common + self::support($org, $base, $participants, $cohortIds->all(), $teamIds->count(), $mentored, $licence, $mentorIds->count(), $quiet, $events);
        // QA GE-009 Mentors who need attention are listed, as on the Mentors page.
        $home['attention'] = array_map(fn (array $r): array => Home::item('shield', 'amber', $r['name'], implode(' · ', $r['alerts']), null, $base.'/mentors'), $flagged);
        // S25 Part B People who chose this organisation at sign-up wait for an admin's yes or no.
        $asked = OrganisationJoinRequest::where('organisation_id', $org->id)->where('status', OrganisationJoinRequest::REQUESTED)->count();
        if ($asked > 0) {
            array_unshift($home['attention'], Home::item('users', 'teal', Labels::plural($asked, 'person', 'people').' asked to join', 'Mentors and students who chose '.$org->name.' when they signed up.', 'Review', $base.'/mentors'));
        }

        return $home;
    }

    /**
     * @param  Collection<int, CohortParticipant>  $participants
     * @param  list<int|string>  $cohortIds
     * @param  array<string, mixed>  $licence
     * @param  Collection<int, Event>  $events
     * @return array<string, mixed>
     */
    private static function support(Organisation $org, string $base, $participants, array $cohortIds, int $teams, int $mentored, array $licence, int $mentors, int $quiet, $events): array
    {
        $joined = $participants->where('status', '!=', 'invited');
        $limit = $licence['participants'] ?? null;
        $certified = Certificate::whereIn('user_id', $joined->pluck('user_id')->filter())->distinct()->count('user_id');
        $growth = Home::months($joined->map(fn (CohortParticipant $p): array => [$p->joined_at ?? $p->invited_at, 1])->all(), true);
        $cohorts = Cohort::with('programme:id,name')->whereIn('id', $cohortIds)->withCount('participants')->latest('starts_on')->limit(4)->get();
        $invited = $participants->where('status', 'invited')->count();

        return [
            'next' => match (true) {
                $cohortIds === [] => ['label' => 'Your next step', 'title' => 'Create your first programme and cohort', 'text' => 'Then share one invite link, or upload a CSV, to bring people in.',
                    'actions' => [Home::action('Add programme', $base, true)]],
                $invited > 0 => ['label' => 'Your next step', 'title' => $invited.' '.($invited === 1 ? 'person has' : 'people have').' not joined yet', 'text' => 'Send a WhatsApp reminder with the cohort link.',
                    'actions' => [Home::action('Open cohort', '/cohorts/'.$cohorts->first()?->id, true)]],
                $quiet > 0 => ['label' => 'Needs attention', 'title' => $quiet.' '.($quiet === 1 ? 'mentor has' : 'mentors have').' had no session in 21 days', 'text' => 'Check in before teams lose momentum.',
                    'actions' => [Home::action('Our mentors', $base.'/mentors', true)]],
                default => ['label' => 'Your next step', 'title' => 'Share your impact', 'text' => 'Download the impact report for funders and your board.',
                    'actions' => $cohorts->first() ? [Home::action('Impact report (CSV)', '/cohorts/'.$cohorts->first()->id.'/report.csv', true)] : []],
            },
            'kpis' => [
                Home::kpi('Participants', $joined->count().($limit ? ' / '.$limit : ''), 'users', 'green', $invited.' invited, not joined yet', ['progress' => $limit ? min(100, (int) round($joined->count() / $limit * 100)) : null]),
                Home::kpi('Cohort teams with a mentor', $mentored.' / '.$teams, 'star', 'violet', $teams > 0 ? round($mentored / $teams * 100).'% of cohort teams' : 'Add teams to a cohort'),
                Home::kpi('Certified', (string) $certified, 'book', 'blue', 'Participants with a course certificate', ['trend' => array_slice($growth['values'], -8)]),
                Home::kpi('Mentors', (string) $mentors, 'shield', 'amber', $quiet > 0 ? $quiet.' '.($quiet === 1 ? 'needs' : 'need').' attention' : 'All active', ['chip' => $quiet > 0 ? ['text' => 'Check in', 'tone' => 'amber'] : null]),
            ],
            'rows' => [
                ['widths' => [1.75, 1], 'panels' => [
                    ['type' => 'chart', 'title' => 'People joined', 'subtitle' => 'Across all cohorts, last 12 months', 'format' => 'number', 'labels' => $growth['labels'],
                        'series' => [['name' => 'Joined', 'values' => $growth['values'], 'tone' => 'green']], 'empty' => $joined->isEmpty() ? 'Joined participants appear here.' : null],
                    ['type' => 'donut', 'title' => 'Participants', 'parts' => array_values(array_filter([
                        ['label' => 'Joined', 'value' => $joined->count(), 'tone' => 'green'], ['label' => 'Invited', 'value' => $invited, 'tone' => 'amber'],
                    ], fn (array $p): bool => $p['value'] > 0)), 'center' => (string) $participants->count(), 'sub' => 'people', 'empty' => 'No participants yet.'],
                ]],
                ['widths' => [1.3, 1], 'panels' => [
                    ['type' => 'progress', 'title' => 'Cohorts', 'link' => ['label' => 'Dashboard', 'href' => $base], 'items' => $cohorts->map(fn (Cohort $c): array => [
                        'title' => $c->programme->name.' · '.$c->name, 'href' => '/cohorts/'.$c->id, 'pct' => $limit ? min(100, (int) round($c->participants_count / max(1, $limit) * 100)) : 0,
                        'text' => $c->participants_count.' participants'.($c->starts_on ? ' · starts '.$c->starts_on->format('M j') : ''), 'chip' => null])->values()->all(),
                        'empty' => 'No cohorts yet.'],
                    self::eventsPanel($events),
                ]],
            ],
            'attention' => [],
        ];
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return array<string, mixed>
     */
    private static function corporate(Organisation $org, string $base, $events): array
    {
        $challenges = Challenge::where('organisation_id', $org->id)->latest('id')->get();
        $open = $challenges->filter(fn (Challenge $c): bool => $c->published_at !== null && $c->winners_announced_at === null);
        $entries = ChallengeSubmission::whereIn('challenge_id', $challenges->pluck('id'))->count();
        $pilots = Pilot::with(['venture:id,name', 'milestones'])->where('organisation_id', $org->id)->latest('id')->get();
        $running = $pilots->where('status', 'running');
        $toSign = $pilots->flatMap(fn (Pilot $p) => $p->milestones->filter(fn ($m): bool => $m->submitted_at !== null && $m->signed_off_at === null)->map(fn ($m): array => [$p, $m]));
        $esd = EsdContribution::where('organisation_id', $org->id)->get();
        $year = $esd->filter(fn (EsdContribution $e): bool => $e->contributed_on->gte(now()->subYear()));
        $byMonth = Home::months($esd->map(fn (EsdContribution $e): array => [$e->contributed_on, (float) $e->amount])->all(), true);
        $judging = $challenges->filter(fn (Challenge $c): bool => $c->published_at !== null && $c->winners_announced_at === null && $c->closes_at->isPast());

        return [
            'next' => match (true) {
                $toSign->isNotEmpty() => ['label' => 'Needs you today', 'title' => 'Sign off a pilot milestone: '.$toSign->first()[1]->title, 'text' => $toSign->first()[0]->venture->name.' sent evidence for your review.',
                    'actions' => [Home::action('Review evidence', '/pilots/'.$toSign->first()[0]->id, true)]],
                $judging->isNotEmpty() => ['label' => 'Your next step', 'title' => 'Choose winners for "'.$judging->first()->title.'"', 'text' => 'Entries are closed and judges have scored them.',
                    'actions' => [Home::action('Entries and judging', '/challenges/'.$judging->first()->slug.'/manage', true)]],
                $challenges->isEmpty() => ['label' => 'Your next step', 'title' => 'Post your first innovation challenge', 'text' => 'Describe a real problem, set a prize and let young innovators solve it.',
                    'actions' => [Home::action('New challenge', $base.'/challenges', true), Home::action('Post a pilot brief', $base.'/pilots')]],
                default => ['label' => 'Your next step', 'title' => 'Record ESD spend for your scorecard', 'text' => 'Grants, loans and supplier development, ready to export for your verification agency.',
                    'actions' => [Home::action('ESD report', $base.'/esd', true), Home::action('Find suppliers', $base.'/suppliers')]],
            },
            'kpis' => [
                Home::kpi('ESD spend (12 months)', Home::rand($year->sum('amount')), 'coin', 'green', Labels::plural($year->count(), 'contribution'), ['trend' => array_slice($byMonth['values'], -8)]),
                Home::kpi('Open challenges', (string) $open->count(), 'flag', 'violet', Labels::plural($entries, 'entry', 'entries').' in total'),
                Home::kpi('Pilots running', (string) $running->count(), 'target', 'blue', $toSign->count().' milestones to sign off', ['chip' => $toSign->isNotEmpty() ? ['text' => 'Action', 'tone' => 'red'] : null]),
                Home::kpi('Pilots completed', (string) $pilots->where('status', 'completed')->count(), 'check', 'amber', 'Results show on each venture'),
            ],
            'rows' => [
                ['widths' => [1.75, 1], 'panels' => [
                    ['type' => 'chart', 'title' => 'ESD spend', 'subtitle' => 'Cumulative, last 12 months', 'format' => 'rand', 'labels' => $byMonth['labels'],
                        'series' => [['name' => 'ESD spend', 'values' => $byMonth['values'], 'tone' => 'green']], 'link' => ['label' => 'ESD report', 'href' => $base.'/esd'],
                        'empty' => $esd->isEmpty() ? 'Record a contribution to see your spend here.' : null],
                    ['type' => 'donut', 'title' => 'By element', 'parts' => array_values(array_filter([
                        ['label' => 'Supplier development', 'value' => (float) $year->where('element', 'supplier_development')->sum('amount'), 'tone' => 'green'],
                        ['label' => 'Enterprise development', 'value' => (float) $year->where('element', 'enterprise_development')->sum('amount'), 'tone' => 'violet'],
                    ], fn (array $p): bool => $p['value'] > 0)), 'center' => Home::short($year->sum('amount')), 'sub' => '12 months', 'empty' => 'No ESD spend yet.'],
                ]],
                ['widths' => [1, 1], 'panels' => [
                    ['type' => 'list', 'title' => 'Challenges', 'link' => ['label' => 'Manage', 'href' => $base.'/challenges'], 'items' => $challenges->take(4)->map(fn (Challenge $c): array => Home::item('flag',
                        $c->winners_announced_at ? 'slate' : ($c->published_at ? 'violet' : 'amber'), $c->title,
                        ($c->winners_announced_at ? 'Winners announced' : ($c->published_at === null ? 'Draft' : ($c->closes_at->isPast() ? 'Judging' : 'Open until '.$c->closes_at->format('M j'))))
                        .' · '.Labels::plural(ChallengeSubmission::where('challenge_id', $c->id)->count(), 'entry', 'entries'), null, '/challenges/'.$c->slug.'/manage'))->all(), 'empty' => 'No challenges yet.'],
                    ['type' => 'list', 'title' => 'Pilots', 'link' => ['label' => 'Pilot briefs', 'href' => $base.'/pilots'], 'items' => $pilots->take(4)->map(fn (Pilot $p): array => Home::item('target',
                        $p->status === 'running' ? 'blue' : ($p->status === 'completed' ? 'green' : 'amber'), $p->title, ($p->venture->name ?? 'Venture').' · '.ucfirst($p->status)
                        .' · '.$p->milestones->whereNotNull('signed_off_at')->count().'/'.$p->milestones->count().' milestones', null, '/pilots/'.$p->id))->all(), 'empty' => 'No pilots yet.'],
                ]],
            ],
            'attention' => $toSign->take(3)->map(fn (array $pm): array => Home::item('check', 'red', 'Sign off: '.$pm[1]->title, $pm[0]->venture->name.' · '.$pm[0]->title, null, '/pilots/'.$pm[0]->id))->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return array<string, mixed>
     */
    private static function eventsPanel($events): array
    {
        return ['type' => 'list', 'title' => 'Upcoming events', 'link' => ['label' => 'New event', 'href' => '/events/create'],
            'items' => $events->map(fn (Event $e): array => Home::item('calendar', 'blue', $e->title, $e->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i')
                .' · '.EventRegistration::where('event_id', $e->id)->where('status', 'registered')->count().' registered', null, '/events/'.$e->slug))->all(),
            'empty' => 'No upcoming events. Host a demo day or workshop.'];
    }

    /**
     * The organisation the home is about: corporates first for the corporate role; campus chapters last for everyone,
     * because ambassadors and chapters have their own page.
     *
     * @param  Collection<int, Organisation>  $orgs
     */
    public static function pick($orgs, bool $corporate): ?Organisation
    {
        return $orgs->sortBy(fn (Organisation $o): int => ($o->type === OrganisationType::CampusChapter ? 10 : 0)
            + ($corporate && ! in_array($o->type, [OrganisationType::Corporate, OrganisationType::Municipality], true) ? 1 : 0))->first();
    }

    /** @return array<string, mixed> */
    private static function none(User $user, bool $corporate): array
    {
        return [
            'hero' => ['greeting' => Home::greeting($user), 'subtitle' => $corporate ? 'Post challenges, pay ventures to pilot solutions and track ESD spend.' : 'Run programmes and cohorts, bring in mentors and report your impact.',
                'badges' => [], 'actions' => [Home::action('Register your organisation', '/organisations', true)]],
            'next' => ['label' => 'Your next step', 'title' => 'Register your organisation', 'text' => 'Add your CIPC or NPO number. Our team verifies it before your page goes public.',
                'actions' => [Home::action('Register', '/organisations', true)]],
            'kpis' => [], 'rows' => [], 'attention' => [],
        ];
    }
}
