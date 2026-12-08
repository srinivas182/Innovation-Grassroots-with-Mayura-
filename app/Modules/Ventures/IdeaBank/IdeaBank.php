<?php

namespace App\Modules\Ventures\IdeaBank;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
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
    /** Decision 1: 10% of the deal value, paid by the buyer. */
    public const COMMISSION_PERCENT = 10;

    /** Decision 2: five unlocks a calendar month with the idea-buyer membership. */
    public const UNLOCKS_PER_MONTH = 5;

    public static function commission(int $amount): int
    {
        return (int) round($amount * self::COMMISSION_PERCENT / 100);
    }

    public static function isBuyer(User $user): bool
    {
        return $user->hasRole(Role::IdeaBuyer->value) || $user->can('staff');
    }

    public static function unlocksLeft(User $user): int
    {
        if ($user->can('staff')) {
            return self::UNLOCKS_PER_MONTH;
        }
        $used = IdeaUnlock::where('buyer_id', $user->id)->where('created_at', '>=', now('Africa/Johannesburg')->startOfMonth())->count();

        return max(0, self::UNLOCKS_PER_MONTH - $used);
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
            '{{innovator.name}}' => $idea->owner->name, '{{buyer.name}}' => $buyer->name, '{{buyer.organisation}}' => $profile->organisation ?? 'no organisation given',
            '{{price}}' => $offer === null ? '' : number_format($offer->amount, 0, '.', ' '),
            '{{commission}}' => $offer === null ? '' : number_format(self::commission($offer->amount), 0, '.', ' '),
            '{{idea.deal}}' => $offer === null ? '' : ($offer->deal === 'licence' ? 'LICENCE' : 'SALE'),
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
        $offer->update(['status' => 'concluded', 'concluded_at' => now(), 'waiting_on' => null]);
        IdeaOfferMessage::create(['idea_offer_id' => $offer->id, 'user_id' => $event->signer->id, 'kind' => 'concluded', 'amount' => $offer->amount, 'created_at' => now()]);
        if ($offer->deal === 'sale') {
            $offer->idea->update(['status' => 'sold']);
            IdeaOffer::where('idea_id', $offer->idea_id)->where('id', '!=', $offer->id)->where('status', 'open')->update(['status' => 'declined', 'waiting_on' => null]);
        }
        foreach ([$offer->idea->owner, $offer->buyer] as $person) {
            app(Notifier::class)->send($person, Category::Ventures, 'Deal concluded: "'.$offer->idea->title.'"',
                'Both of you signed. Payment is made directly between you; the commission is invoiced to the buyer.', '/idea-offers/'.$offer->id, 'Open the deal');
        }
    }
}
