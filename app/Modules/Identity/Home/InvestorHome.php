<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\Models\WatchlistItem;
use App\Modules\Investing\Support\AngelAcademy;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Collection;

/** S21.2 Investor home: portfolio, where the money is, matching deals and what needs a decision. */
final class InvestorHome
{
    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $profile = InvestorAccess::profile($user);
        if ($profile?->onboarded_at === null) {
            return self::notOnboarded($user);
        }

        $holdings = InvestorPortfolioController::holdings($user);
        $value = array_sum(array_map(fn (array $h): float => (float) ($h['estimate']['value'] ?? $h['amount']), $holdings));
        $invested = array_sum(array_column($holdings, 'amount'));
        $thisYear = array_sum(array_map(fn (array $h): int => str_starts_with((string) $h['closedOnIso'], now()->format('Y')) ? (int) $h['amount'] : 0, $holdings));
        $open = Commitment::with('venture:id,name,slug,sector')->where('user_id', $user->id)->whereIn('status', ['awaiting_signature', 'signed', 'countersigned'])->get();
        $watching = WatchlistItem::where('user_id', $user->id)->pluck('venture_id')->map(fn ($id): int => (int) $id)->all();
        $decisions = InvestorDecision::where('user_id', $user->id)->latest('id')->get()->unique('venture_id');
        $wantIds = $decisions->where('decision', 'invest')->pluck('venture_id')->diff($open->pluck('venture_id'))->values();
        $heldIds = Venture::whereIn('slug', array_column($holdings, 'slug'))->pluck('id');
        $onTime = $heldIds->filter(fn ($id): bool => VentureUpdate::where('venture_id', $id)->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', now()->subDays(45))->exists())->count();
        $fica = FicaCheck::current($user);
        $verified = InvestorAccess::isVerified($user);

        // Deals: matches first, then the newest listings.
        $cards = $verified ? PitchFeed::query($user, [])->limit(30)->get()->map(fn (Venture $v): array => PitchFeed::card($v, $watching, $profile) + ['id' => $v->id]) : collect();
        $matches = $cards->filter(fn (array $c): bool => $c['match'] !== null && $c['match']['met'] === $c['match']['of']);
        $deals = $matches->concat($cards->diffKeys($matches))->take(3)->values();
        $heldSlugs = array_column($holdings, 'slug');

        // Chart: money in and the estimate, month by month.
        $in = Home::months(array_map(fn (array $h): array => [$h['closedOnIso'] ?: null, (float) $h['amount']], $holdings), true);
        $est = Home::months(array_map(fn (array $h): array => [$h['closedOnIso'] ?: null, (float) ($h['estimate']['value'] ?? $h['amount'])], $holdings), true);

        // Where the money is: holdings by sector, plus open commitments.
        $bySector = [];
        foreach ($holdings as $h) {
            $label = self::sector($h['sector']);
            $bySector[$label] = ($bySector[$label] ?? 0) + (float) ($h['estimate']['value'] ?? $h['amount']);
        }
        foreach ($open as $c) {
            $label = self::sector($c->venture->sector).' (committed)';
            $bySector[$label] = ($bySector[$label] ?? 0) + (float) $c->amount;
        }
        arsort($bySector);
        $tones = ['green', 'violet', 'amber', 'blue', 'teal', 'rose'];
        $parts = [];
        foreach (array_slice($bySector, 0, 6, true) as $label => $amount) {
            $parts[] = ['label' => $label, 'value' => $amount, 'tone' => $tones[count($parts)]];
        }
        $focus = $profile->goal_sectors ?: ($profile->sectors ?? []);
        $heldSectors = array_unique(array_map(fn (array $h): string => (string) $h['sector'], $holdings));
        $missing = array_values(array_diff($focus, $heldSectors));
        $note = $missing === [] || $holdings === [] ? null
            : 'Your focus includes '.self::sector($missing[0]).', but none of your money is there yet.';

        $goalAmount = (int) ($profile->goal_amount ?? 0);
        $next = self::next($user, $open, $wantIds, $fica, $profile->readiness_passed_at !== null, $verified);

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => $matches->count() > 0 ? $matches->count().' listed '.($matches->count() === 1 ? 'venture matches' : 'ventures match').' everything in your preferences.'
                    : 'Every venture here was approved by its mentor and checked by our team.',
                'badges' => array_values(array_filter([$fica ? 'FICA verified' : null, AngelAcademy::certificate($user) !== null ? 'Angel Investor Academy' : null,
                    $profile->isMember() ? 'Member' : null])),
                'actions' => [Home::action('Discover pitches', '/investor/pitches', true), Home::action('My portfolio', '/investor/portfolio')],
            ],
            'next' => $next,
            'kpis' => [
                Home::kpi('Portfolio value', Home::rand($value), 'pie', 'violet', count($holdings).' '.(count($holdings) === 1 ? 'venture' : 'ventures').' · at latest round price',
                    ['trend' => array_slice($est['values'], -8), 'delta' => $invested > 0 ? ['text' => self::change($value, $invested), 'up' => $value >= $invested] : null]),
                Home::kpi('Invested this year', Home::rand($thisYear), 'coin', 'green', $goalAmount > 0 ? round($thisYear / $goalAmount * 100).'% of your '.Home::rand($goalAmount).' goal' : 'Set a yearly goal in your portfolio',
                    ['progress' => $goalAmount > 0 ? min(100, (int) round($thisYear / $goalAmount * 100)) : null]),
                Home::kpi('Deals you are following', (string) count(array_unique(array_merge($watching, $decisions->whereIn('decision', ['interested', 'invest'])->pluck('venture_id')->all()))),
                    'eye', 'blue', $open->count() > 0 ? $open->count().' commitment in progress' : count($watching).' on your watchlist'),
                Home::kpi('Founder updates on time', $heldIds->isEmpty() ? '–' : $onTime.' / '.$heldIds->count(), 'check', 'amber',
                    $heldIds->isEmpty() ? 'Shows once you hold an investment' : 'Updated in the last 45 days',
                    ['chip' => $heldIds->isEmpty() ? null : ($onTime === $heldIds->count() ? ['text' => 'Healthy', 'tone' => 'green'] : ['text' => 'Chase updates', 'tone' => 'amber'])]),
            ],
            'rows' => [
                ['widths' => [1.75, 1], 'panels' => [
                    ['type' => 'chart', 'title' => 'Portfolio value', 'subtitle' => 'Estimated at each venture’s latest verified round', 'format' => 'rand', 'labels' => $est['labels'],
                        'series' => [['name' => 'Estimated value', 'values' => $est['values'], 'tone' => 'violet'], ['name' => 'Amount invested', 'values' => $in['values'], 'tone' => 'slate', 'dashed' => true]],
                        'empty' => $holdings === [] ? 'Your portfolio appears here once a round you invested in is verified.' : null],
                    ['type' => 'donut', 'title' => 'Where your money is', 'link' => ['label' => 'Portfolio', 'href' => '/investor/portfolio'], 'parts' => $parts,
                        'center' => Home::short($value + $open->sum('amount')), 'sub' => count($holdings).' held · '.$open->count().' committed', 'note' => $note,
                        'empty' => 'Nothing invested yet.'],
                ]],
                ['panels' => [[
                    'type' => 'cards', 'title' => $matches->isNotEmpty() ? 'Matches your preferences' : 'Newly listed', 'link' => ['label' => 'See all pitches', 'href' => '/investor/pitches'],
                    'cards' => $deals->map(fn (array $c): array => self::card($c, $heldSlugs))->all(),
                    'empty' => $verified ? 'No ventures are listed right now. New ones appear here first.' : (InvestorAccess::lockedReason($user) ?? 'Finish your investor checks to see pitches.'),
                ]]],
            ],
            'attention' => self::attention($user, $open, $fica, $heldIds->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<int, string>  $heldSlugs
     * @return array<string, mixed>
     */
    private static function card(array $c, array $heldSlugs): array
    {
        $raised = (int) Commitment::where('venture_id', $c['id'])->whereNotIn('status', ['withdrawn'])->sum('amount');
        $mentor = Venture::with('pitch:id,venture_id,mentor_approved_by')->find($c['id'])?->pitch?->mentor_approved_by;
        $tags = array_values(array_filter([
            ['text' => self::sector($c['sector']), 'tone' => 'amber'], ['text' => self::sector((string) $c['province']), 'tone' => 'slate'],
            $c['dealType'] ? ['text' => $c['dealType'], 'tone' => 'blue'] : null, $c['grade'] ? ['text' => 'Risk grade '.$c['grade'], 'tone' => 'violet'] : null,
        ]));

        return [
            'name' => $c['name'], 'line' => $c['tagline'], 'initials' => Home::initials($c['name']), 'tone' => Home::tone($c['name']), 'tags' => $tags,
            'mentor' => $mentor ? User::whereKey($mentor)->value('name') : null, 'detail' => $c['passport'],
            'raised' => $raised, 'target' => (int) ($c['amount'] ?? 0), 'meta' => $c['listedOn'] ? 'Listed '.$c['listedOn'] : null,
            'chip' => in_array($c['slug'], $heldSlugs, true) ? ['text' => 'In your portfolio', 'tone' => 'green']
                : ($c['watching'] ? ['text' => 'Watching', 'tone' => 'blue'] : ($c['match'] !== null && $c['match']['met'] === $c['match']['of'] ? ['text' => 'Match', 'tone' => 'green'] : null)),
            'href' => '/investor/pitches/'.$c['slug'],
        ];
    }

    /**
     * @param  Collection<int, Commitment>  $open
     * @param  Collection<int, mixed>  $wantIds
     * @return array<string, mixed>
     */
    private static function next(User $user, $open, $wantIds, bool $fica, bool $ready, bool $verified): array
    {
        $sign = $open->firstWhere('status', 'awaiting_signature');
        if ($sign !== null) {
            return ['label' => 'Your next step', 'title' => 'Sign your commitment to '.$sign->venture->name,
                'text' => 'Your '.Home::rand($sign->amount).' commitment waits for your signature with a one-time code.',
                'actions' => [Home::action('Sign now', '/investor/pitches/'.$sign->venture->slug.'/workspace', true)]];
        }
        if (! $verified) {
            return ['label' => 'Your next step', 'title' => 'Finish your investor checks', 'text' => InvestorAccess::lockedReason($user) ?? 'Pitches open once your checks are done.',
                'actions' => [Home::action('Continue', '/investor/check', true)]];
        }
        if ($wantIds->isNotEmpty()) {
            $v = Venture::find($wantIds->first());
            if ($v !== null) {
                return ['label' => 'Your next step', 'title' => 'You want to invest in '.$v->name, 'text' => 'Read the latest documents, ask your last questions, then commit through escrow.',
                    'actions' => [Home::action('Review and commit', '/investor/pitches/'.$v->slug.'/workspace', true), Home::action('Open data room', '/investor/pitches/'.$v->slug.'/data-room')]];
            }
        }
        if (! $ready) {
            return ['label' => 'Before your first investment', 'title' => 'Take the 2-minute "Before you invest" check', 'text' => 'It is needed once, before you commit to any round.',
                'actions' => [Home::action('Start the check', '/investor/check', true)]];
        }
        if (! $fica) {
            return ['label' => 'Before you commit', 'title' => 'Complete FICA for investing', 'text' => 'Escrow partners need it once a year before money moves.',
                'actions' => [Home::action('Complete FICA', '/investor/fica', true)]];
        }

        return ['label' => 'Your next step', 'title' => 'Find your next investment', 'text' => 'Filter by sector, province, stage and deal type, or invest with a club or syndicate.',
            'actions' => [Home::action('Discover pitches', '/investor/pitches', true), Home::action('Investment clubs', '/investor/clubs')]];
    }

    /**
     * @param  Collection<int, Commitment>  $open
     * @param  list<int|string>  $heldIds
     * @return list<array<string, mixed>>
     */
    private static function attention(User $user, $open, bool $fica, array $heldIds): array
    {
        $items = [];
        foreach ($open as $c) {
            $items[] = Home::item('pen', $c->status === 'awaiting_signature' ? 'red' : 'amber', $c->venture->name.': '.Home::rand($c->amount),
                Commitment::STATUSES[$c->status] ?? $c->status, null, '/investor/pitches/'.$c->venture->slug.'/workspace');
        }
        if (! $fica && $open->isNotEmpty()) {
            $items[] = Home::item('shield', 'red', 'Complete FICA for investing', 'Needed before you pay into escrow', null, '/investor/fica');
        }
        foreach (VentureUpdate::with('venture:id,name,slug')->whereIn('venture_id', $heldIds)->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', now()->subDays(14))->latest('submitted_at')->limit(2)->get() as $u) {
            $items[] = Home::item('doc', 'blue', $u->venture->name.' monthly update', 'Revenue '.Home::rand($u->revenue).' · '.(int) $u->customers.' customers · '.(int) $u->jobs.' jobs',
                Home::ago($u->submitted_at), '/investor/portfolio/'.$u->venture->slug);
        }
        $answered = InvestorQuestion::where('user_id', $user->id)->whereNotNull('answered_at')->where('answered_at', '>=', now()->subDays(14))->latest('answered_at')->limit(2)->get();
        $ventures = Venture::whereIn('id', $answered->pluck('venture_id'))->get(['id', 'name', 'slug'])->keyBy('id');
        foreach ($answered as $q) {
            $v = $ventures->get($q->venture_id);
            if ($v !== null) {
                $items[] = Home::item('msg', 'green', $v->name.' answered your question', mb_strimwidth($q->body, 0, 80, '…'), Home::ago($q->answered_at),
                    '/investor/pitches/'.$v->slug.'/workspace');
            }
        }

        return array_slice($items, 0, 5);
    }

    /** @return array<string, mixed> */
    private static function notOnboarded(User $user): array
    {
        return [
            'hero' => ['greeting' => Home::greeting($user), 'subtitle' => 'Back mentor-approved South African ventures, with escrow and a licensed partner.', 'badges' => [],
                'actions' => [Home::action('Set up investing', '/investor/onboarding', true)]],
            'next' => ['label' => 'Your next step', 'title' => 'Set up your investor profile', 'text' => 'Three short steps: how you invest, the checks, and what you look for.',
                'actions' => [Home::action('Start', '/investor/onboarding', true)]],
            'kpis' => [
                Home::kpi('Ventures listed', (string) PitchFeed::listed()->count(), 'rocket', 'green', 'Mentor-approved and checked'),
                Home::kpi('Smallest investment', 'R1 000', 'coin', 'violet', 'Through a licensed escrow partner'),
                Home::kpi('Investor fee', '0%', 'pie', 'blue', 'Founders pay the success fee'),
                Home::kpi('Setup time', '5 min', 'clock', 'amber', 'Onboarding, then FICA once a year'),
            ],
            'rows' => [], 'attention' => [],
        ];
    }

    private static function sector(?string $value): string
    {
        return ucfirst(str_replace(['_', '-'], ' ', (string) $value));
    }

    private static function change(float $value, float $base): string
    {
        $pct = $base > 0 ? round(($value - $base) / $base * 100) : 0;

        return ($pct >= 0 ? '+' : '').$pct.'% vs invested';
    }
}
