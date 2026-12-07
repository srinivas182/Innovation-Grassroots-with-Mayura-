<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Support\InvestorAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S6-C2 The investor's portfolio of verified rounds, public only if they choose, amounts only if they choose. */
class InvestorPortfolioController extends Controller
{
    /** @return list<array{venture: string, slug: string, amount: int, closedOn: string, verifiedOn: string|null}> */
    public static function holdings(User $user): array
    {
        $rounds = FundingRound::verified()->whereIn('id', Commitment::where('user_id', $user->id)->where('status', 'closed')->select('round_id'))->get()->keyBy('id');

        return Commitment::with(['venture:id,name,slug'])->where('user_id', $user->id)->where('status', 'closed')->whereIn('round_id', $rounds->keys())->latest('id')->get()
            ->map(function (Commitment $c) use ($rounds): array {
                $round = $rounds->get((int) $c->round_id);

                return [
                    'venture' => $c->venture->name, 'slug' => $c->venture->slug, 'amount' => $c->amount,
                    'closedOn' => $round?->closed_at->toFormattedDateString() ?? '', 'verifiedOn' => $round?->verified_at?->toFormattedDateString(),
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
            'holdings' => $profile->portfolio_amounts ? $holdings : array_map(fn (array $h): array => array_merge($h, ['amount' => null]), $holdings),
            'showAmounts' => $profile->portfolio_amounts,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = InvestorAccess::profile($user);
        abort_if($profile === null, 403);
        $data = $request->validate(['portfolio_public' => ['required', 'boolean'], 'portfolio_amounts' => ['required', 'boolean']]);
        $profile->update($data);

        return back()->with('status', 'portfolio-saved');
    }
}
