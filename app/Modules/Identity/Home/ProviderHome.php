<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\ProviderReview;
use App\Modules\Ecosystem\Models\QuoteRequest;

/** S21.3 Service provider home: new leads, quotes and won work, and the reputation founders see. */
final class ProviderHome
{
    private const STATUS = ['requested' => 'Waiting for your quote', 'quoted' => 'Quote sent', 'accepted' => 'Won: do the work', 'completed' => 'Work done',
        'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];

    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $profile = ProviderProfile::where('user_id', $user->id)->first();
        if ($profile === null || $profile->verified_at === null) {
            return self::setup($user, $profile);
        }
        $leads = QuoteRequest::with(['user:id,name', 'venture:id,name'])->where('provider_profile_id', $profile->id)->latest('id')->get();
        $waiting = $leads->whereIn('status', ['requested', 'open']);
        $won = $leads->whereIn('status', ['accepted', 'completed']);
        $quoted = $leads->whereNotNull('quoted_at');
        $reviews = ProviderReview::where('provider_profile_id', $profile->id)->get();
        $rating = $reviews->isEmpty() ? null : round((float) $reviews->avg('rating'), 1);
        $value = Home::months($won->map(fn (QuoteRequest $q): array => [$q->accepted_at, (float) $q->amount])->all(), true);
        $winRate = $quoted->count() > 0 ? (int) round($won->count() / $quoted->count() * 100) : null;

        return [
            'hero' => [
                'greeting' => Home::greeting($user), 'title' => $profile->business_name, 'initials' => Home::initials($profile->business_name), 'tone' => Home::tone($profile->business_name),
                'subtitle' => $waiting->isNotEmpty() ? $waiting->count().' '.($waiting->count() === 1 ? 'founder is' : 'founders are').' waiting for a quote.' : 'Founders find you in the provider directory.',
                'badges' => array_values(array_filter(['Credentials checked', $rating !== null ? '★ '.$rating.' from '.$reviews->count().' reviews' : null])),
                'actions' => [Home::action('Leads and listing', '/provider', true), Home::action('Public listing', '/providers/'.$profile->slug)],
            ],
            'next' => $waiting->isNotEmpty()
                ? ['label' => 'Your next step', 'title' => 'Quote for '.($waiting->first()->user->name ?? 'a founder'), 'text' => mb_strimwidth((string) $waiting->first()->need, 0, 120, '…'),
                    'actions' => [Home::action('Send quote', '/provider', true)]]
                : ['label' => 'Your next step', 'title' => $profile->perk ? 'Your perk is live' : 'Add a perk for platform founders', 'text' => $profile->perk ?: 'A first consultation free, or a founder discount, wins more leads.',
                    'actions' => [Home::action('Edit listing', '/provider', true)]],
            'kpis' => [
                Home::kpi('New leads', (string) $waiting->count(), 'users', 'green', $leads->count().' in total'),
                Home::kpi('Work won', Home::rand($won->sum('amount')), 'coin', 'violet', $won->count().' jobs', ['trend' => array_slice($value['values'], -8)]),
                Home::kpi('Win rate', $winRate !== null ? $winRate.'%' : '–', 'target', 'blue', $quoted->count().' quotes sent'),
                Home::kpi('Rating', $rating !== null ? (string) $rating : '–', 'star', 'amber', $reviews->count().' reviews from founders'),
            ],
            'rows' => [
                ['widths' => [1.75, 1], 'panels' => [
                    ['type' => 'chart', 'title' => 'Work won', 'subtitle' => 'Accepted quotes, cumulative', 'format' => 'rand', 'labels' => $value['labels'],
                        'series' => [['name' => 'Won', 'values' => $value['values'], 'tone' => 'violet']], 'empty' => $won->isEmpty() ? 'Accepted quotes appear here.' : null],
                    ['type' => 'funnel', 'title' => 'Your pipeline', 'rows' => [
                        ['label' => 'Requests', 'value' => $leads->count(), 'tone' => 'slate'], ['label' => 'Quoted', 'value' => $quoted->count(), 'tone' => 'blue'],
                        ['label' => 'Won', 'value' => $won->count(), 'tone' => 'green'], ['label' => 'Reviewed', 'value' => $reviews->count(), 'tone' => 'teal'],
                    ]],
                ]],
                ['widths' => [1.3, 1], 'panels' => [
                    ['type' => 'list', 'title' => 'Leads', 'link' => ['label' => 'All leads', 'href' => '/provider'], 'items' => $leads->take(5)->map(fn (QuoteRequest $q): array => Home::item(
                        'brief', in_array($q->status, ['requested', 'open'], true) ? 'red' : ($q->status === 'accepted' ? 'green' : 'slate'),
                        ($q->user->name ?? 'Founder').($q->venture ? ' · '.$q->venture->name : ''), (self::STATUS[$q->status] ?? ucfirst($q->status)).($q->amount ? ' · '.Home::rand($q->amount) : ''),
                        Home::ago($q->created_at), '/provider'))->all(), 'empty' => 'No leads yet. Share your listing.'],
                    ['type' => 'list', 'title' => 'Latest reviews', 'link' => ['label' => 'Listing', 'href' => '/providers/'.$profile->slug], 'items' => $reviews->sortByDesc('id')->take(3)
                        ->map(fn (ProviderReview $r): array => Home::item('star', 'amber', str_repeat('★', (int) $r->rating).str_repeat('☆', 5 - (int) $r->rating), $r->body ? mb_strimwidth($r->body, 0, 90, '…') : null,
                            Home::ago($r->created_at)))->values()->all(), 'empty' => 'Reviews appear after founders mark work done.'],
                ]],
            ],
            'attention' => $waiting->take(3)->map(fn (QuoteRequest $q): array => Home::item('clock', 'red', 'Quote for '.($q->user->name ?? 'a founder'), mb_strimwidth((string) $q->need, 0, 80, '…'),
                Home::ago($q->created_at), '/provider'))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function setup(User $user, ?ProviderProfile $profile): array
    {
        [$title, $text] = match (true) {
            $profile === null => ['Set up your listing', 'Services, provinces, price guide and proof of registration or membership.'],
            $profile->submitted_at === null => ['Finish and send your listing', 'Our team checks your credentials before founders see you.'],
            default => ['Our team is checking your credentials', 'You will be told as soon as the check is done.'],
        };

        return [
            'hero' => ['greeting' => Home::greeting($user), 'subtitle' => 'Help township founders with tax, legal, design and more, and win work.', 'badges' => [],
                'actions' => [Home::action('My listing', '/provider', true)]],
            'next' => ['label' => 'Your next step', 'title' => $title, 'text' => $text, 'actions' => [Home::action('Open listing', '/provider', true)]],
            'kpis' => [], 'rows' => [], 'attention' => [],
        ];
    }
}
