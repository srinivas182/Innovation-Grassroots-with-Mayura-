<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use App\Support\Labels;

/** S21.3 Idea buyer home: new ideas in your sectors, your NDAs and every negotiation's status. */
final class IdeaBuyerHome
{
    private const STATUS = ['open' => 'Negotiating', 'accepted' => 'Agreed: sign the agreement', 'concluded' => 'Signed: pay into escrow', 'transferred' => 'Transferred',
        'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];

    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $profile = IdeaBuyerProfile::where('user_id', $user->id)->first();
        $interests = $profile->interests ?? [];
        $offers = IdeaOffer::with('idea:id,title,slug')->where('buyer_id', $user->id)->latest('updated_at')->get();
        $unlocks = IdeaUnlock::where('buyer_id', $user->id)->get();
        $left = IdeaBank::unlocksLeft($user);
        $ideas = Idea::where('status', 'listed')->where('owner_id', '!=', $user->id)->where('deal', '!=', 'team')->latest('registered_at')->limit(30)->get()
            ->sortByDesc(fn (Idea $i): int => in_array($i->sector, $interests, true) ? 1 : 0)->take(3);
        $yourTurn = $offers->filter(fn (IdeaOffer $o): bool => $o->status === 'open' && $o->waiting_on === $user->id);
        $toPay = $offers->where('status', 'concluded');
        $spent = (int) $offers->where('status', 'transferred')->sum(fn (IdeaOffer $o): int => (int) $o->amount + (int) $o->commission_amount);

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => $profile?->organisation ? 'Buying for '.$profile->organisation.'. Every idea is time-stamped and protected by an NDA.' : 'Every idea is time-stamped. Read the teaser, sign an NDA, then make an offer.',
                'badges' => [$left.' unlocks left this month'],
                'actions' => [Home::action('Browse the Idea Bank', '/idea-bank', true), Home::action('My deals', '/idea-bank/deals')],
            ],
            'next' => match (true) {
                $yourTurn->isNotEmpty() => ['label' => 'Your turn', 'title' => 'Reply to the offer on "'.$yourTurn->first()->idea->title.'"', 'text' => 'Accept, counter or send a message.',
                    'actions' => [Home::action('Open negotiation', '/idea-offers/'.$yourTurn->first()->id, true)]],
                $toPay->isNotEmpty() => ['label' => 'Your next step', 'title' => 'Pay into escrow for "'.$toPay->first()->idea->title.'"', 'text' => 'Use reference '.$toPay->first()->escrow_reference.'. The idea transfers when funds arrive.',
                    'actions' => [Home::action('Payment details', '/idea-offers/'.$toPay->first()->id, true)]],
                $interests === [] => ['label' => 'Your next step', 'title' => 'Tell innovators what you are looking for', 'text' => 'Ideas in your sectors are shown first.',
                    'actions' => [Home::action('Set interests', '/idea-bank/profile', true)]],
                default => ['label' => 'Your next step', 'title' => 'Unlock an idea that fits', 'text' => 'Sign an NDA with a one-time code to read the full idea.',
                    'actions' => [Home::action('Browse ideas', '/idea-bank', true)]],
            },
            'kpis' => [
                // QA E2E-35 The membership the unlocks come from, and whether it is paid up.
                Home::kpi('Unlocks left', $left.' / '.IdeaBank::UNLOCKS_PER_MONTH, 'key', 'green', self::membership($user).' · renews on the 1st', ['progress' => (int) round($left / IdeaBank::UNLOCKS_PER_MONTH * 100)]),
                Home::kpi('NDAs signed', (string) $unlocks->whereNotNull('signed_at')->count(), 'shield', 'blue', $unlocks->whereNull('signed_at')->count().' waiting for your signature'),
                Home::kpi('Open negotiations', (string) $offers->whereIn('status', ['open', 'accepted', 'concluded'])->count(), 'msg', 'amber', $yourTurn->count().' waiting for you'),
                Home::kpi('Ideas acquired', (string) $offers->where('status', 'transferred')->count(), 'bulb', 'violet', $spent > 0 ? Home::rand($spent).' incl. commission' : 'Paid through escrow'),
            ],
            'rows' => [
                ['panels' => [['type' => 'cards', 'title' => $interests === [] ? 'New in the Idea Bank' : 'Ideas in your sectors', 'link' => ['label' => 'Idea Bank', 'href' => '/idea-bank'],
                    'cards' => $ideas->map(fn (Idea $i): array => [
                        'name' => $i->title, 'line' => $i->teaser, 'initials' => Home::initials($i->title), 'tone' => Home::tone($i->title),
                        'tags' => array_values(array_filter([['text' => Labels::of($i->sector), 'tone' => 'amber'], ['text' => Idea::DEALS[$i->deal] ?? $i->deal, 'tone' => 'blue'],
                            ['text' => Idea::READINESS[$i->readiness] ?? '', 'tone' => 'green']], fn (array $t): bool => $t['text'] !== '')),
                        'detail' => $i->asking_price ? 'Asking '.Home::rand($i->asking_price) : 'Open to offers', 'meta' => 'Registered '.$i->registered_at?->format('M j'),
                        'chip' => $unlocks->where('idea_id', $i->id)->whereNotNull('signed_at')->isNotEmpty() ? ['text' => 'Unlocked', 'tone' => 'green'] : null,
                        'href' => '/idea-bank/'.$i->slug,
                    ])->values()->all(), 'empty' => 'No ideas listed right now.']]],
                ['widths' => [1.3, 1], 'panels' => [
                    ['type' => 'list', 'title' => 'My deals', 'link' => ['label' => 'All deals', 'href' => '/idea-bank/deals'], 'items' => $offers->take(5)->map(fn (IdeaOffer $o): array => Home::item(
                        'bulb', in_array($o->status, ['open', 'accepted', 'concluded'], true) ? 'amber' : ($o->status === 'transferred' ? 'green' : 'slate'), $o->idea->title,
                        (self::STATUS[$o->status] ?? $o->status).' · '.Home::rand($o->amount), $o->status === 'open' && $o->waiting_on === $user->id ? 'Your turn' : Home::ago($o->updated_at), '/idea-offers/'.$o->id))->values()->all(),
                        'empty' => 'No offers yet. Unlock an idea to make one.'],
                    ['type' => 'list', 'title' => 'Open challenges', 'link' => ['label' => 'Challenges', 'href' => '/challenges'],
                        'items' => Challenge::whereNotNull('published_at')->where('closes_at', '>', now())->orderBy('closes_at')->limit(3)->get()
                            ->map(fn (Challenge $c): array => Home::item('flag', 'violet', $c->title, $c->prize_description, 'closes '.$c->closes_at->format('M j'), '/challenges/'.$c->slug))->all(),
                        'empty' => 'No open challenges.'],
                ]],
            ],
            'attention' => array_slice(array_merge(
                $yourTurn->map(fn (IdeaOffer $o): array => Home::item('msg', 'red', 'Your turn: '.$o->idea->title, 'Price on the table '.Home::rand($o->amount), null, '/idea-offers/'.$o->id))->values()->all(),
                $offers->where('status', 'accepted')->map(fn (IdeaOffer $o): array => Home::item('pen', 'amber', 'Sign the agreement for '.$o->idea->title, 'Both sides sign with a code', null, '/idea-offers/'.$o->id))->values()->all(),
                $toPay->map(fn (IdeaOffer $o): array => Home::item('coin', 'blue', 'Pay into escrow: '.$o->idea->title, 'Reference '.$o->escrow_reference, null, '/idea-offers/'.$o->id))->values()->all(),
            ), 0, 5),
        ];
    }

    /** "Idea buyer membership R300/month, active" or what is missing. */
    public static function membership(User $user): string
    {
        $sub = Subscription::with('plan')->where('user_id', $user->id)->whereHas('plan', fn ($q) => $q->where('audience', 'idea_buyer'))->latest('id')->first();
        if ($sub === null) {
            return 'Membership: not paid yet';
        }
        $price = 'R'.number_format(intdiv($sub->plan->price_cents, 100), 0, '.', ' ').'/'.$sub->plan->interval;

        return $sub->plan->name.' '.$price.', '.match ($sub->status) {
            'active' => 'active'.($sub->current_period_end ? ' until '.$sub->current_period_end->format('j M Y') : ''),
            'past_due' => 'payment overdue', 'cancelled' => 'cancelled', default => str_replace('_', ' ', $sub->status),
        };
    }
}
