<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaOfferMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S8-C Offers, counter-offers, messages and the deal (IB-07 to IB-09). */
class IdeaOfferController extends Controller
{
    public function store(Request $request, Idea $idea, Notifier $notifier): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(IdeaBank::isBuyer($user) && $idea->status === 'listed' && IdeaBank::canSeeFull($user, $idea) && $idea->owner_id !== $user->id, 403);
        $data = $request->validate([
            'deal' => ['required', Rule::in($idea->deal === 'either' ? ['sale', 'licence'] : [$idea->deal])],
            'amount' => ['required', 'integer', 'min:1000', 'max:1000000000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            // ★ Decision 1: the buyer confirms they have seen the commission before making the offer.
            'commission_seen' => ['accepted'],
        ]);
        if (IdeaOffer::where('idea_id', $idea->id)->where('buyer_id', $user->id)->whereIn('status', ['open', 'accepted'])->exists()) {
            throw ValidationException::withMessages(['amount' => 'You already have an offer on this idea. Continue that negotiation.']);
        }
        $offer = IdeaOffer::create(['idea_id' => $idea->id, 'buyer_id' => $user->id, 'deal' => $data['deal'], 'amount' => $data['amount'], 'terms' => $data['terms'] ?? null,
            'status' => 'open', 'waiting_on' => $idea->owner_id]);
        IdeaOfferMessage::create(['idea_offer_id' => $offer->id, 'user_id' => $user->id, 'kind' => 'offer', 'amount' => $offer->amount, 'body' => $offer->terms, 'created_at' => now()]);
        app(RecordAuditEvent::class)->handle('idea.offer_made', $offer, [], ['amount' => $offer->amount]);
        $notifier->send($idea->owner, Category::Ventures, 'New offer for "'.$idea->title.'": R'.number_format($offer->amount, 0, '.', ' '),
            'Accept, decline or make a counter-offer.', '/idea-offers/'.$offer->id, 'Open the offer', urgent: true);

        return redirect('/idea-offers/'.$offer->id);
    }

    public function show(Request $request, IdeaOffer $offer): Response
    {
        $user = $this->user($request);
        $this->party($user, $offer);
        $idea = $offer->idea;

        return Inertia::render('idea-bank/offer', [
            'offer' => [
                'id' => $offer->id, 'idea' => ['slug' => $idea->slug, 'title' => $idea->title], 'deal' => $offer->deal, 'amount' => $offer->amount,
                // ★ Shown on every screen of the negotiation, before anyone signs.
                'commission' => IdeaBank::commission($offer->amount), 'commissionPercent' => IdeaBank::COMMISSION_PERCENT,
                'terms' => $offer->terms, 'status' => $offer->status, 'statusLabel' => IdeaOffer::STATUSES[$offer->status] ?? $offer->status,
                'document' => $offer->legal_document_id, 'concludedOn' => $offer->concluded_at?->toFormattedDateString(),
            ],
            'role' => $offer->buyer_id === $user->id ? 'buyer' : 'innovator',
            'yourTurn' => $offer->waiting_on === $user->id,
            'buyer' => $offer->buyer->name,
            'messages' => $offer->messages()->with('user:id,name')->get()->map(fn (IdeaOfferMessage $m): array => [
                'id' => $m->id, 'who' => $m->user_id === $user->id ? 'You' : $m->user->name, 'kind' => $m->kind, 'amount' => $m->amount, 'body' => $m->body,
                'at' => $m->created_at->toDayDateTimeString(),
            ])->values(),
        ]);
    }

    public function respond(Request $request, IdeaOffer $offer, LegalSigning $signing, Notifier $notifier): RedirectResponse
    {
        $user = $this->user($request);
        $this->party($user, $offer);
        $data = $request->validate([
            'action' => ['required', Rule::in(['counter', 'accept', 'decline', 'withdraw', 'message'])],
            'amount' => ['required_if:action,counter', 'nullable', 'integer', 'min:1000', 'max:1000000000'],
            'body' => ['required_if:action,message', 'nullable', 'string', 'max:3000'],
        ]);
        $action = $data['action'];
        $isBuyer = $offer->buyer_id === $user->id;
        $other = $isBuyer ? $offer->idea->owner : $offer->buyer;

        if ($action !== 'message') {
            abort_unless($offer->status === 'open', 409);
            abort_if($action === 'withdraw' && ! $isBuyer, 403);
            abort_if(in_array($action, ['counter', 'accept'], true) && $offer->waiting_on !== $user->id, 403, 'It is the other side\'s turn.');
        }

        match ($action) {
            'counter' => $offer->update(['amount' => (int) $data['amount'], 'waiting_on' => $other->id]),
            'decline' => $offer->update(['status' => 'declined', 'waiting_on' => null]),
            'withdraw' => $offer->update(['status' => 'withdrawn', 'waiting_on' => null]),
            'accept' => $offer->update(['status' => 'accepted', 'waiting_on' => null]),
            default => null,
        };
        IdeaOfferMessage::create(['idea_offer_id' => $offer->id, 'user_id' => $user->id, 'kind' => $action,
            'amount' => $action === 'counter' ? (int) $data['amount'] : ($action === 'accept' ? $offer->amount : null), 'body' => $data['body'] ?? null, 'created_at' => now()]);

        if ($action === 'accept') {
            $document = $signing->make('idea_agreement', IdeaBank::legalValues($offer->idea, $offer->buyer, $offer),
                [['user_id' => $offer->idea->owner_id, 'role' => 'innovator'], ['user_id' => $offer->buyer_id, 'role' => 'buyer']], $offer,
                appendix: $offer->terms === null ? null : "Further terms agreed:\n".$offer->terms);
            $offer->update(['legal_document_id' => $document->id]);
        }
        app(RecordAuditEvent::class)->handle('idea.offer_'.$action, $offer, [], ['amount' => $offer->amount]);

        $titles = [
            'counter' => 'Counter-offer on "'.$offer->idea->title.'": R'.number_format($offer->amount, 0, '.', ' '),
            'accept' => 'Offer accepted for "'.$offer->idea->title.'". Sign the agreement',
            'decline' => 'Offer declined for "'.$offer->idea->title.'"',
            'withdraw' => 'Offer withdrawn for "'.$offer->idea->title.'"',
            'message' => 'New message about "'.$offer->idea->title.'"',
        ];
        $notifier->send($other, Category::Ventures, $titles[$action], $data['body'] ?? null, '/idea-offers/'.$offer->id, 'Open the negotiation', urgent: $action === 'accept');

        return back()->with('status', 'offer-'.$action);
    }

    private function party(User $user, IdeaOffer $offer): void
    {
        abort_unless($offer->buyer_id === $user->id || $offer->idea->owner_id === $user->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
