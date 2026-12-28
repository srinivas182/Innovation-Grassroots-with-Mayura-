<?php

namespace App\Modules\Ventures\IdeaBank;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaFee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S55 The idea marketplace's money and matching rules (client brief 28 Dec 2026).
 *
 * Four fees, each switchable by HQ: listing an idea or a prototype (seller), unlocking a full idea (buyer, beyond the
 * membership's monthly unlocks), a featured spot at the top of a category (seller), and the success commission on a
 * deal (buyer, already in IdeaBank). Grassroots Enterprise can cover the listing fee when its conditions are met.
 * While fees are off (the pilot) every amount is still shown, marked as covered, so people see how it will work.
 */
final class IdeaMarket
{
    public const DEFAULTS = [
        'fees_on' => false,
        'listing_idea' => 9900,
        'listing_prototype' => 29900,
        'unlock' => 4900,
        'featured_7' => 14900,
        'featured_30' => 44900,
        'featured_max' => 3,
        'cover_first_listing' => true,
        'cover_youth' => true,
        'cover_certified' => true,
    ];

    public const FEES = [
        'listing' => 'Listing fee',
        'featured_7' => 'Featured for 7 days',
        'featured_30' => 'Featured for 30 days',
        'unlock' => 'Extra unlock',
    ];

    /** @return array<string, int|bool> */
    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) SiteSettings::get('idea_market'), self::DEFAULTS));
    }

    public static function feesOn(): bool
    {
        return (bool) self::settings()['fees_on'];
    }

    /**
     * What a fee costs this person, and whether Grassroots Enterprise covers it, with the reason in plain words.
     *
     * @return array{cents: int, covered: bool, reason: string|null}
     */
    public static function quote(User $user, string $fee, ?Idea $idea = null): array
    {
        $s = self::settings();
        $cents = (int) match ($fee) {
            'listing' => $idea !== null && $idea->isPrototype() ? $s['listing_prototype'] : $s['listing_idea'],
            'featured_7' => $s['featured_7'],
            'featured_30' => $s['featured_30'],
            default => $s['unlock'],
        };
        if (! $s['fees_on']) {
            return ['cents' => $cents, 'covered' => true, 'reason' => 'Covered by Grassroots Enterprise during the pilot'];
        }
        if ($fee === 'listing') {
            $age = $user->date_of_birth?->age;
            $reason = match (true) {
                $s['cover_first_listing'] && ! Idea::where('owner_id', $user->id)->whereIn('listing_fee', ['paid', 'covered'])->exists() => 'Your first listing is covered by Grassroots Enterprise',
                $s['cover_youth'] && $age !== null && $age <= 35 => 'Covered by Grassroots Enterprise for innovators aged 35 and under',
                $s['cover_certified'] && VentureBuilder::holders()->where('user_id', $user->id)->exists() => 'Covered by Grassroots Enterprise for Venture Builder certified innovators',
                default => null,
            };

            return ['cents' => $cents, 'covered' => $reason !== null, 'reason' => $reason];
        }

        return ['cents' => $cents, 'covered' => false, 'reason' => null];
    }

    /**
     * Charge a fee: covered fees settle at once; others get an invoice the person pays with the usual payment options.
     */
    public static function charge(User $user, string $fee, ?Idea $idea = null, int $quantity = 1): IdeaFee
    {
        $quote = self::quote($user, $fee, $idea);
        $record = IdeaFee::create(['user_id' => $user->id, 'idea_id' => $idea?->id, 'fee' => $fee, 'quantity' => $quantity,
            'amount_cents' => $quote['cents'] * $quantity, 'status' => 'due', 'covered_reason' => $quote['covered'] ? $quote['reason'] : null]);
        if ($quote['covered']) {
            self::settle($record, 'covered');

            return $record;
        }
        $label = self::FEES[$fee].($idea !== null ? ': '.$idea->title : '').($quantity > 1 ? ' (x'.$quantity.')' : '');
        $invoice = app(Billing::class)->oneOff($user, 'idea_'.$fee, 'Idea Bank: '.$label, $record->amount_cents, ['name' => $user->name], 7);
        $record->update(['invoice_id' => $invoice->id]);

        return $record;
    }

    /** Called when an invoice is paid. */
    public static function invoicePaid(Invoice $invoice): void
    {
        $record = IdeaFee::where('invoice_id', $invoice->id)->where('status', 'due')->first();
        if ($record !== null) {
            self::settle($record, 'paid');
        }
    }

    /** The fee is paid or covered: list the idea, start the featured spot, or add the unlocks. */
    public static function settle(IdeaFee $record, string $how): void
    {
        DB::transaction(function () use ($record, $how): void {
            $record->update(['status' => $how, 'settled_at' => now()]);
            $idea = $record->idea;
            match (true) {
                $record->fee === 'listing' && $idea !== null => $idea->forceFill(['listing_fee' => $how, 'status' => $idea->status === 'awaiting_fee' ? 'listed' : $idea->status,
                    'fee_note' => $record->covered_reason])->save(),
                str_starts_with($record->fee, 'featured_') && $idea !== null => $idea->forceFill(['featured_until' => ($idea->isFeatured() ? $idea->featured_until : now())
                    ->copy()->addDays($record->fee === 'featured_30' ? 30 : 7)])->save(),
                $record->fee === 'unlock' => IdeaBuyerProfile::firstOrCreate(['user_id' => $record->user_id])->increment('extra_unlocks', $record->quantity),
                default => null,
            };
        });
        app(RecordAuditEvent::class)->handle('idea_bank.fee_'.$how, $record, [], ['fee' => $record->fee, 'cents' => $record->amount_cents]);
        if ($how === 'paid') {
            app(Notifier::class)->send($record->user, Category::Ventures, match (true) {
                $record->fee === 'listing' => 'Your idea is listed',
                str_starts_with($record->fee, 'featured_') => 'Your idea is featured',
                default => 'Unlocks added',
            }, $record->idea?->title, $record->idea !== null ? '/ideas/'.$record->idea->slug : '/idea-bank', 'Open');
        }
    }

    /** Featured spots still free in a category. */
    public static function featuredSpotsLeft(string $sector): int
    {
        $taken = Idea::where('sector', $sector)->where('status', 'listed')->where('featured_until', '>', now())->count();

        return max(0, (int) self::settings()['featured_max'] - $taken);
    }

    /**
     * How well an idea fits a buyer's preferences, with reasons in plain words. A buyer with no preferences sees everything unranked.
     *
     * @return array{score: int, reasons: list<string>}
     */
    public static function fit(?IdeaBuyerProfile $profile, Idea $idea): array
    {
        if ($profile === null) {
            return ['score' => 0, 'reasons' => []];
        }
        $reasons = [];
        $score = 0;
        if (in_array($idea->sector, $profile->interests ?? [], true)) {
            $score += 3;
            $reasons[] = 'In a sector you follow';
        }
        $kind = $idea->isPrototype() ? 'prototype' : 'idea';
        if (in_array($kind, $profile->kinds ?? [], true)) {
            $score += 1;
            $reasons[] = $kind === 'prototype' ? 'A working prototype, as you asked' : 'An idea to build yourself, as you asked';
        }
        $deals = $profile->deals ?? [];
        if ($deals !== [] && ($idea->deal === 'either' ? array_intersect(['sale', 'licence'], $deals) !== [] : in_array($idea->deal, $deals, true))) {
            $score += 1;
            $reasons[] = 'Offered as '.strtolower(Idea::DEALS[$idea->deal] ?? $idea->deal);
        }
        if ($profile->budget_max !== null && $idea->asking_price !== null && $idea->asking_price <= $profile->budget_max) {
            $score += 1;
            $reasons[] = 'Within your budget';
        }

        return ['score' => $score, 'reasons' => $reasons];
    }

    /**
     * Listed ideas for a shelf: featured first (newest feature first), then the rest.
     *
     * @return Collection<int, Idea>
     */
    public static function shelf(?string $sector = null, ?string $kind = null, ?string $search = null, int $limit = 60): Collection
    {
        return Idea::with('owner:id,name')->where('status', 'listed')->where('deal', '!=', 'team')
            ->when($sector, fn ($q, $s) => $q->where('sector', $s))
            ->when($kind === 'prototype', fn ($q) => $q->where('readiness', 'prototype'))
            ->when($kind === 'idea', fn ($q) => $q->where('readiness', '!=', 'prototype'))
            ->when($search, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($t, '%_').'%')->orWhere('teaser', 'like', '%'.addcslashes($t, '%_').'%')))
            ->orderByRaw('CASE WHEN featured_until > ? THEN 0 ELSE 1 END', [now()])->latest('registered_at')->limit($limit)->get();
    }
}
