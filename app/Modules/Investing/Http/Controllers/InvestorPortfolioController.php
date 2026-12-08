<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Portfolio\Valuation;
use App\Modules\Investing\Support\AngelAcademy;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\Syndicates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S6-C2 The investor's portfolio of verified rounds, public only if they choose, amounts only if they choose. */
class InvestorPortfolioController extends Controller
{
    /**
     * @return list<array{venture: string, slug: string, sector: string|null, amount: int, percent: float|null, via: string|null, nomineeReference: string|null, closedOn: string, closedOnIso: string, verifiedOn: string|null, exit: string|null, shares: int|null, estimate: array{value: int, price: float, roundOn: string}|null}>
     */
    public static function holdings(User $user): array
    {
        $rounds = FundingRound::verified()->whereIn('id', Commitment::where('user_id', $user->id)->where('status', 'closed')->select('round_id'))->get()->keyBy('id');
        $exits = VentureExit::where('status', 'checked')->whereIn('venture_id', $rounds->pluck('venture_id'))->get()->keyBy('venture_id');

        return Commitment::with(['venture:id,name,slug,sector'])->where('user_id', $user->id)->where('status', 'closed')->whereIn('round_id', $rounds->keys())->latest('id')->get()
            ->map(function (Commitment $c) use ($rounds, $exits, $user): array {
                $round = $rounds->get((int) $c->round_id);
                $row = $round === null ? null : collect($round->cap_table)->firstWhere('investor_id', $user->id);
                // S14.3 Through a syndicate the investor owns a share of the syndicate's line.
                $through = $round === null ? null : Syndicates::lookThrough($c, $round);
                $exit = $exits->get($c->venture_id);

                return [
                    'venture' => $c->venture->name, 'slug' => $c->venture->slug, 'sector' => $c->venture->sector, 'amount' => $c->amount,
                    'percent' => $through !== null ? $through['percent'] : ($row === null ? null : round((float) $row['percent'], 2)),
                    'via' => $through['via'] ?? null, 'nomineeReference' => $through['nomineeReference'] ?? null,
                    'closedOn' => $round?->closed_at->toFormattedDateString() ?? '', 'closedOnIso' => $round?->closed_at->toDateString() ?? '',
                    'verifiedOn' => $round?->verified_at?->toFormattedDateString(),
                    'exit' => $exit === null ? null : (VentureExit::KINDS[$exit->kind] ?? $exit->kind).' '.$exit->exit_on->format('M Y'),
                    // S15.5 Shares bought in this round and an estimate at the latest verified round price (within 3 years).
                    'shares' => $shares = ($through !== null ? $through['shares'] : ($row === null ? null : (int) $row['new'])),
                    'estimate' => $shares === null || $exit !== null ? null : Valuation::estimate($c->venture_id, $shares),
                ];
            })->values()->all();
    }

    public function show(User $investor): Response
    {
        $profile = InvestorProfile::where('user_id', $investor->id)->first();
        abort_unless($profile !== null && $profile->portfolio_public, 404);
        $holdings = self::holdings($investor);

        return Inertia::render('investing/portfolio', [
            'name' => $investor->name,
            // ★ Projects always show; amounts and stake sizes only if the investor chooses.
            'holdings' => array_map(fn (array $h): array => [
                'venture' => $h['venture'], 'slug' => $h['slug'], 'closedOn' => $h['closedOn'], 'exit' => $h['exit'],
                'amount' => $profile->portfolio_amounts ? $h['amount'] : null, 'percent' => $profile->portfolio_stakes ? $h['percent'] : null,
            ], $holdings),
            'showAmounts' => $profile->portfolio_amounts,
            'showStakes' => $profile->portfolio_stakes,
            'certificate' => AngelAcademy::certificate($investor),
            'alumni' => Referrals::isAlumni($investor),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = InvestorAccess::profile($user);
        abort_if($profile === null, 403);
        $data = $request->validate(['portfolio_public' => ['required', 'boolean'], 'portfolio_amounts' => ['required', 'boolean'], 'portfolio_stakes' => ['sometimes', 'boolean']]);
        $profile->update($data);

        return back()->with('status', 'portfolio-saved');
    }
}
