<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S55 The public idea marketplace: anyone can browse categories, featured ideas and teasers without an account.
 * Seller names and the full idea stay private until a buyer signs in, signs an NDA and unlocks it.
 */
class IdeaMarketController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'sector' => ['nullable', Rule::in(Industries::slugs())], 'kind' => ['nullable', Rule::in(['idea', 'prototype'])], 'q' => ['nullable', 'string', 'max:80'],
        ]);
        $ideas = IdeaMarket::shelf($filters['sector'] ?? null, $filters['kind'] ?? null, $filters['q'] ?? null, 60);
        $counts = Idea::where('status', 'listed')->where('deal', '!=', 'team')->selectRaw('sector, count(*) as n')->groupBy('sector')->pluck('n', 'sector');

        return Inertia::render('public/idea-market', [
            'ideas' => $ideas->map(fn (Idea $i): array => self::card($i))->values(),
            'featured' => IdeaMarket::shelf(null, null, null, 200)->filter(fn (Idea $i): bool => $i->isFeatured())->take(6)->map(fn (Idea $i): array => self::card($i))->values(),
            'categories' => collect(Industries::slugs())->map(fn (string $s): array => ['slug' => $s, 'label' => Labels::of($s), 'count' => (int) ($counts[$s] ?? 0)])
                ->filter(fn (array $c): bool => $c['count'] > 0)->sortByDesc('count')->values(),
            'totals' => [
                'ideas' => Idea::where('status', 'listed')->where('deal', '!=', 'team')->where('readiness', '!=', 'prototype')->count(),
                'prototypes' => Idea::where('status', 'listed')->where('deal', '!=', 'team')->where('readiness', 'prototype')->count(),
                'sold' => Idea::where('status', 'sold')->count(),
            ],
            'filters' => ['sector' => $filters['sector'] ?? '', 'kind' => $filters['kind'] ?? '', 'q' => $filters['q'] ?? ''],
            'signedIn' => $request->user() !== null,
            'commissionPercent' => IdeaBank::commissionPercent(),
        ]);
    }

    public function show(Request $request, Idea $idea): Response
    {
        abort_unless($idea->status === 'listed' && $idea->deal !== 'team', 404);

        return Inertia::render('public/idea-market-show', [
            'idea' => self::card($idea) + ['problem' => $idea->problem, 'fingerprint' => $idea->fingerprint, 'interviews' => $idea->interviews],
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'signedIn' => $request->user() !== null,
        ]);
    }

    /** @return array<string, mixed> Never the seller's name or the full idea. */
    public static function card(Idea $i): array
    {
        return [
            'slug' => $i->slug, 'title' => $i->title, 'teaser' => $i->teaser, 'sector' => Labels::of($i->sector), 'sectorSlug' => $i->sector,
            'deal' => Idea::DEALS[$i->deal] ?? $i->deal, 'askingPrice' => $i->asking_price, 'registeredOn' => $i->registered_at?->format('j M Y'),
            'kind' => $i->isPrototype() ? 'prototype' : 'idea', 'readiness' => Idea::READINESS[$i->readiness] ?? $i->readiness,
            'featured' => $i->isFeatured(), 'prototypeChecked' => $i->isPrototype() && $i->proof_verified_at !== null,
            'certified' => VentureBuilder::holders()->where('user_id', $i->owner_id)->exists(),
        ];
    }

    /** S59 Check a transaction completion certificate: what was completed and when, never who. */
    public function verify(string $code): Response
    {
        $offer = IdeaOffer::with('idea:id,title')->where('certificate_code', strtoupper($code))->whereIn('status', ['transferred'])->first();

        return Inertia::render('public/idea-deal-verify', [
            'code' => strtoupper($code),
            'deal' => $offer === null ? null : [
                'idea' => $offer->idea->title, 'kind' => $offer->deal === 'sale' ? 'sale' : 'licence',
                'completed' => $offer->funds_received_at?->copy()->setTimezone('Africa/Johannesburg')->format('j F Y'), 'reference' => $offer->escrow_reference,
            ],
        ]);
    }
}
