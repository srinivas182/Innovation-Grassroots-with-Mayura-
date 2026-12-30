<?php

namespace App\Modules\Ventures\IdeaBank;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaOfferMessage;
use App\Modules\Ventures\Models\IdeaUnlock;

/** S8-C Rules of the Idea Bank: who may see what, unlock quota, commission, and what signing does. */
class IdeaBank
{
    /** Decision 1: 10% of the deal value, paid by the buyer; only on a completed deal (S19.4, set in Admin → Idea deals). */
    public const COMMISSION_PERCENT = 10;

    /** S19.4 Guidance price ranges (R) by readiness, until Admin → Idea deals changes them. */
    public const GUIDANCE = ['idea' => [5000, 25000], 'validated' => [20000, 100000], 'prototype' => [75000, 500000]];

    /** S19.4 Said plainly wherever an idea is registered or shown. */
    public const PROTECTION_NOTICE = 'Registering an idea and asking buyers to sign an NDA prove who had the idea first, and when. They are not a patent: '
        .'in South Africa an idea on its own is not protected, and anyone may build something similar on their own. Speak to a patent attorney if your idea is an invention.';

    public static function commissionPercent(): float
    {
        return (float) (SiteSettings::get('idea_bank')['commission_percent'] ?? self::COMMISSION_PERCENT);
    }

    /** @return array{0: int, 1: int} */
    public static function guidance(string $readiness): array
    {
        $ranges = array_merge(self::GUIDANCE, (array) (SiteSettings::get('idea_bank')['guidance'] ?? []));

        return array_map('intval', $ranges[$readiness] ?? self::GUIDANCE['idea']);
    }

    /** Decision 2: five unlocks a calendar month with the idea-buyer membership. */
    public const UNLOCKS_PER_MONTH = 5;

    public static function commission(int $amount): int
    {
        return (int) round($amount * self::commissionPercent() / 100);
    }

    /** @return list<array{slug: string, title: string, organisation: string|null, prize: string|null, closes: string}> Challenges open now. */
    public static function openChallenges(): array
    {
        return Challenge::with('organisation:id,name')->whereNotNull('published_at')->whereNull('winners_announced_at')
            ->where('opens_at', '<=', now())->where('closes_at', '>=', now())->orderBy('closes_at')->limit(6)->get()
            ->map(fn (Challenge $c): array => ['slug' => $c->slug, 'title' => $c->title, 'organisation' => $c->organisation->name,
                'prize' => $c->prize_description, 'closes' => $c->closes_at->format('j M Y')])->values()->all();
    }

    /** Members with the idea-buyer plan (and staff): five unlocks a month included. */
    public static function isBuyer(User $user): bool
    {
        return $user->hasRole(Role::IdeaBuyer->value) || $user->can('staff');
    }

    /**
     * S55 Anyone in the ecosystem may browse and buy ideas: innovators, mentors, investors, organisations, philanthropists.
     * Under-18s see the open challenges instead.
     */
    public static function canBrowse(User $user): bool
    {
        return $user->date_of_birth === null || $user->date_of_birth->age >= 18;
    }

    /**
     * S56 Unlocking (an NDA) and making an offer are legally binding, so the buyer must be a Verified member first.
     * Browsing teasers stays open to everyone.
     */
    public static function isVerifiedBuyer(User $user): bool
    {
        return $user->verified_at !== null || $user->can('staff');
    }

    public const VERIFY_FIRST = 'Get verified first: unlocking an idea and making an offer are legally binding, so buyers need a checked ID. It takes a few minutes under Verified member.';

    /** S56 True when the buyer mentors (or mentored) a team the seller belongs to: a conflict of interest to declare. */
    public static function mentorsSeller(User $buyer, Idea $idea): bool
    {
        return Mentorship::where('mentor_id', $buyer->id)->whereHas('team.members', fn ($q) => $q->where('users.id', $idea->owner_id))->exists();
    }

    /** Unlocks this calendar month that came from the monthly allowance (not from bought unlocks). */
    private static function monthlyLeft(User $user): int
    {
        if ($user->can('staff')) {
            return self::UNLOCKS_PER_MONTH;
        }
        // S55 Members get five a month; while Idea Bank fees are off, everyone does.
        $allowance = self::isBuyer($user) || ! IdeaMarket::feesOn() ? self::UNLOCKS_PER_MONTH : 0;
        // QA E2E-37 An unlock is used when the NDA is signed. An NDA waiting for a signature holds a place for 7 days, then frees it.
        $used = IdeaUnlock::where('buyer_id', $user->id)->where('used_credit', false)->where(fn ($q) => $q->where('signed_at', '>=', now('Africa/Johannesburg')->startOfMonth())
            ->orWhere(fn ($p) => $p->whereNull('signed_at')->where('created_at', '>=', now()->subDays(7))))->count();

        return max(0, $allowance - $used);
    }

    public static function unlocksLeft(User $user): int
    {
        return self::monthlyLeft($user) + (int) IdeaBuyerProfile::where('user_id', $user->id)->value('extra_unlocks');
    }

    /** S55 Use the monthly allowance first, then a bought unlock. Null when none is left. */
    public static function takeUnlock(User $user, Idea $idea): ?IdeaUnlock
    {
        if (self::monthlyLeft($user) > 0) {
            return IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $user->id]);
        }
        $taken = IdeaBuyerProfile::where('user_id', $user->id)->where('extra_unlocks', '>', 0)->decrement('extra_unlocks');

        return $taken > 0 ? IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $user->id, 'used_credit' => true]) : null;
    }

    public static function unlock(User $user, Idea $idea): ?IdeaUnlock
    {
        return IdeaUnlock::where('idea_id', $idea->id)->where('buyer_id', $user->id)->first();
    }

    /** ★ The full text: only the innovator, and buyers who signed the NDA. Not even staff. */
    public static function canSeeFull(User $user, Idea $idea): bool
    {
        return $idea->owner_id === $user->id || self::unlock($user, $idea)?->signed_at !== null;
    }

    /** @return array<string, string> */
    public static function legalValues(Idea $idea, User $buyer, ?IdeaOffer $offer = null): array
    {
        $profile = IdeaBuyerProfile::where('user_id', $buyer->id)->first();

        return [
            '{{idea.title}}' => $idea->title, '{{idea.fingerprint}}' => (string) $idea->fingerprint,
            '{{idea.registered}}' => $idea->registered_at?->timezone('Africa/Johannesburg')->format('j F Y H:i').' (South African time)',
            '{{innovator.name}}' => $idea->owner->name, '{{buyer.name}}' => $buyer->name, '{{buyer.organisation}}' => $organisation = (string) ($offer->organisation ?? $profile->organisation ?? ''),
            // QA E2E-39 A buyer without an organisation signs in their own name, without a placeholder in the text.
            ...(blank($organisation) ? [' of {{buyer.organisation}}' => ', acting in their personal capacity,'] : []),
            '{{price}}' => $offer === null ? '' : number_format($offer->amount, 0, '.', ' '),
            '{{commission}}' => $offer === null ? '' : number_format(self::commission($offer->amount), 0, '.', ' '),
            '{{idea.deal}}' => $offer === null ? '' : match ($offer->deal) {
                'licence' => 'LICENCE', 'royalty' => 'LICENCE WITH ROYALTY', default => 'SALE',
            },
        ];
    }

    public static function onSigned(LegalDocumentSigned $event): void
    {
        if (! $event->completed) {
            return;
        }
        $unlock = IdeaUnlock::with('idea')->where('legal_document_id', $event->document->id)->first();
        if ($unlock !== null) {
            $unlock->update(['signed_at' => now()]);
            app(Notifier::class)->send($unlock->idea->owner, Category::Ventures, 'A buyer signed the NDA for "'.$unlock->idea->title.'"',
                'They can now read the full idea. You will be told if they make an offer.', '/ideas/'.$unlock->idea->slug, 'Open your idea');

            return;
        }
        $offer = IdeaOffer::with(['idea.owner', 'buyer'])->where('legal_document_id', $event->document->id)->first();
        if ($offer === null || $offer->status !== 'accepted') {
            return;
        }
        // S19.4 The commission is fixed at signing; the buyer pays into escrow before the idea is transferred.
        $offer->update(['status' => 'concluded', 'concluded_at' => now(), 'waiting_on' => null, 'commission_percent' => self::commissionPercent(),
            'commission_amount' => self::commission($offer->amount), 'escrow_reference' => 'GE-IDEA-'.str_pad((string) $offer->id, 6, '0', STR_PAD_LEFT)]);
        IdeaDealPaperwork::snapshotBank($offer);
        IdeaOfferMessage::create(['idea_offer_id' => $offer->id, 'user_id' => $event->signer->id, 'kind' => 'concluded', 'amount' => $offer->amount, 'created_at' => now()]);
        if ($offer->amount === 0) {
            self::transfer($offer, 'No upfront payment: royalties only.');

            return;
        }
        $instructions = Partners::active('escrow')?->payment_instructions;
        $pay = 'R'.number_format($offer->amount + (int) $offer->commission_amount, 0, '.', ' ');
        app(Notifier::class)->send($offer->buyer, Category::Ventures, 'Signed: pay '.$pay.' into escrow for "'.$offer->idea->title.'"',
            ($instructions !== null ? str_replace(['{reference}', '{amount}'], [(string) $offer->escrow_reference, $pay], $instructions) : 'Use the reference '.$offer->escrow_reference.'.')
            .' The idea is transferred when the funds arrive.', '/idea-offers/'.$offer->id, 'Open the deal', urgent: true);
        app(Notifier::class)->send($offer->idea->owner, Category::Ventures, 'Signed: "'.$offer->idea->title.'"',
            'The buyer now pays into escrow. You are paid R'.number_format($offer->amount, 0, '.', ' ').' once the funds arrive.', '/idea-offers/'.$offer->id, 'Open the deal');
    }

    /** Funds are in escrow (or nothing was due upfront): the idea passes to the buyer. */
    public static function transfer(IdeaOffer $offer, ?string $note = null): void
    {
        $offer->update(['status' => 'transferred', 'funds_received_at' => $offer->funds_received_at ?? now(), 'escrow_note' => $note ?? $offer->escrow_note]);
        // S59 The invoice and the completion certificate are issued as soon as the transaction is completed.
        IdeaDealPaperwork::issue($offer);
        if ($offer->deal === 'sale') {
            $offer->idea->update(['status' => 'sold']);
            IdeaOffer::where('idea_id', $offer->idea_id)->where('id', '!=', $offer->id)->where('status', 'open')->update(['status' => 'declined', 'waiting_on' => null]);
        }
        foreach ([$offer->idea->owner, $offer->buyer] as $person) {
            app(Notifier::class)->send($person, Category::Ventures, 'Deal complete: "'.$offer->idea->title.'"',
                ($offer->deal === 'sale' ? 'The idea now belongs to the buyer.' : 'The licence has started.').' Your invoice and completion certificate are on the deal page.',
                '/idea-offers/'.$offer->id, 'Open the deal');
        }
    }
}
