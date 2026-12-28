<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Support\Industries;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Ventures\Enums\DealType;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Collection;

/**
 * S54 The investors that fit a certified venture, best fit first, with the reasons in plain words.
 * An investor stays anonymous to the team until they say they are interested; contact details are never shown.
 */
final class InvestorMatches
{
    /** @return Collection<int, array{id: int, name: string, revealed: bool, met: int, of: int, reasons: list<string>, focus: list<string>, sentOn: string|null, viewed: bool, decision: string|null}> */
    public static function for(Venture $venture, int $limit = 12): Collection
    {
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $latest = InvestorDecision::latestFor($venture->id);
        $intros = PitchIntroduction::where('venture_id', $venture->id)->get()->keyBy('investor_id');
        // A team member who also invests never appears as a match for their own venture.
        $own = $venture->team?->members()->pluck('users.id')->all() ?? [];

        return InvestorProfile::with('user:id,name,verified_at')->whereNotNull('onboarded_at')->whereNotIn('user_id', $own)->get()
            ->filter(fn (InvestorProfile $p): bool => InvestorAccess::isVerified($p->user))
            ->map(function (InvestorProfile $p) use ($venture, $pitch, $latest, $intros): array {
                $match = PitchFeed::match($venture, $pitch, $p);
                $decision = $latest[$p->user_id] ?? null;
                $intro = $intros->get($p->user_id);
                $revealed = in_array($decision, ['interested', 'invest'], true);

                return [
                    'id' => $p->user_id,
                    'name' => $revealed ? $p->user->name : self::label($p),
                    'revealed' => $revealed,
                    'met' => $match['met'] ?? 0,
                    'of' => $match['of'] ?? 0,
                    'reasons' => self::reasons($venture, $pitch, $p),
                    'focus' => self::focus($p),
                    'sentOn' => $intro?->sent_at?->format('j M Y'),
                    'viewed' => $intro?->viewed_at !== null,
                    'decision' => $decision,
                ];
            })
            // Open investors (no stated focus) still count; anyone who fits on nothing is left out.
            ->filter(fn (array $m): bool => $m['of'] === 0 || $m['met'] > 0)
            ->sortByDesc(fn (array $m): float => $m['of'] === 0 ? 0.5 : $m['met'] / $m['of'] + $m['met'] / 100)
            ->take($limit)->values();
    }

    public static function label(InvestorProfile $p): string
    {
        $kind = match ($p->investor_type) {
            'company', 'entity', 'trust' => 'Investment company',
            'fund' => 'Fund',
            default => 'Angel investor',
        };
        $where = ! empty($p->provinces) && count($p->provinces) === 1 ? ' in '.(Province::tryFrom($p->provinces[0])?->label() ?? $p->provinces[0]) : '';

        return $kind.$where.' #'.$p->user_id;
    }

    /** @return list<string> */
    private static function reasons(Venture $v, ?Pitch $pitch, InvestorProfile $p): array
    {
        return array_values(array_filter([
            ! empty($p->sectors) && in_array($v->sector, $p->sectors, true) ? 'Invests in '.(Industries::label($v->sector) ?? $v->sector) : null,
            ! empty($p->stages) && in_array($v->stage->value, $p->stages, true) ? 'Backs '.$v->stage->value.'-stage ventures' : null,
            ! empty($p->provinces) && in_array($v->province, $p->provinces, true) ? 'Focus on '.(Province::tryFrom((string) $v->province)?->label() ?? $v->province) : null,
            ! empty($p->deal_types) && $pitch?->deal_type !== null && in_array($pitch->deal_type->value, $p->deal_types, true) ? 'Does '.strtolower($pitch->deal_type->label()).' deals' : null,
            empty($p->sectors) && empty($p->stages) && empty($p->provinces) && empty($p->deal_types) ? 'Open to all sectors and stages' : null,
        ]));
    }

    /** @return list<string> */
    private static function focus(InvestorProfile $p): array
    {
        $ticket = $p->ticket_min !== null || $p->ticket_max !== null
            ? 'Cheque '.($p->ticket_min !== null ? 'R'.number_format($p->ticket_min, 0, '.', ' ') : 'any').' to '.($p->ticket_max !== null ? 'R'.number_format($p->ticket_max, 0, '.', ' ') : 'any')
            : null;

        return array_values(array_filter([
            ...array_map(fn (string $s): string => (string) (Industries::label($s) ?? $s), array_slice($p->sectors ?? [], 0, 3)),
            ...array_map(fn (string $d): string => DealType::tryFrom($d)?->label() ?? $d, array_slice($p->deal_types ?? [], 0, 2)),
            $ticket,
        ]));
    }

    /** True when this investor appears in the venture's matches. */
    public static function isMatch(Venture $venture, User $investor): bool
    {
        return self::for($venture, 200)->contains('id', $investor->id);
    }
}
