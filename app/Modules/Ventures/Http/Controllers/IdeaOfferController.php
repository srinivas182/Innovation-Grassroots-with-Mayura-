<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaDealPaperwork;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaOfferMessage;
use App\Modules\Ventures\Models\SellerBankAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** S8-C Offers, counter-offers, messages and the deal (IB-07 to IB-09). */
class IdeaOfferController extends Controller
{
    public function store(Request $request, Idea $idea, Notifier $notifier): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(IdeaBank::canBrowse($user) && $idea->status === 'listed' && IdeaBank::canSeeFull($user, $idea) && $idea->owner_id !== $user->id, 403);
        abort_if($idea->deal === 'team', 403, 'This innovator is looking for a team, not a buyer.');
        if (! IdeaBank::isVerifiedBuyer($user)) {
            throw ValidationException::withMessages(['amount' => IdeaBank::VERIFY_FIRST]);
        }
        $conflict = IdeaBank::mentorsSeller($user, $idea);
        $data = $request->validate([
            // S56 who the buyer acts for (blank: in their own name), and a mentor's declaration.
            'organisation' => ['nullable', 'string', 'max:150'],
            'mentor_declared' => $conflict ? ['required', 'accepted'] : ['nullable'],
            'deal' => ['required', Rule::in($idea->deal === 'either' ? ['sale', 'licence'] : [$idea->deal])],
            // S19.4 a royalty deal may have no upfront payment.
            'amount' => ['required', 'integer', $idea->deal === 'royalty' ? 'min:0' : 'min:100', 'max:1000000000'],
            'royalty_percent' => [Rule::requiredIf($idea->deal === 'royalty'), 'nullable', 'numeric', 'between:0.5,30'],
            'royalty_years' => [Rule::requiredIf($idea->deal === 'royalty'), 'nullable', 'integer', 'between:1,20'],
            'terms' => ['nullable', 'string', 'max:3000'],
            // ★ Decision 1: the buyer confirms they have seen the commission before making the offer.
            'commission_seen' => ['accepted'],
        ], ['mentor_declared.required' => 'Please confirm that you mentor this innovator. They and HQ will see this.']);
        if (IdeaOffer::where('idea_id', $idea->id)->where('buyer_id', $user->id)->whereIn('status', ['open', 'accepted'])->exists()) {
            throw ValidationException::withMessages(['amount' => 'You already have an offer on this idea. Continue that negotiation.']);
        }
        $offer = IdeaOffer::create(['idea_id' => $idea->id, 'buyer_id' => $user->id, 'organisation' => filled($data['organisation'] ?? null) ? trim($data['organisation']) : null,
            'mentor_declared_at' => $conflict ? now() : null, 'deal' => $data['deal'], 'amount' => $data['amount'], 'terms' => $data['terms'] ?? null,
            'status' => 'open', 'waiting_on' => $idea->owner_id,
            'royalty_percent' => $data['deal'] === 'royalty' ? $data['royalty_percent'] : null, 'royalty_years' => $data['deal'] === 'royalty' ? $data['royalty_years'] : null]);
        IdeaOfferMessage::create(['idea_offer_id' => $offer->id, 'user_id' => $user->id, 'kind' => 'offer', 'amount' => $offer->amount, 'body' => $offer->terms, 'created_at' => now()]);
        app(RecordAuditEvent::class)->handle('idea.offer_made', $offer, [], ['amount' => $offer->amount, 'organisation' => $offer->organisation, 'mentor_declared' => $conflict]);
        if ($conflict) {
            foreach (User::role([Role::Admin->value, Role::Moderator->value])->get() as $staff) {
                $notifier->send($staff, Category::Ventures, 'A mentor made an offer on their learner\'s idea', $user->name.' offered R'.number_format($offer->amount, 0, '.', ' ')
                    .' for "'.$idea->title.'" and declared that they mentor the innovator.', '/admin/idea-deals', 'Review');
            }
        }
        $notifier->send($idea->owner, Category::Ventures, 'New offer for "'.$idea->title.'": R'.number_format($offer->amount, 0, '.', ' '),
            'Accept, decline or make a counter-offer.', '/idea-offers/'.$offer->id, 'Open the offer', urgent: true);

        return redirect('/idea-offers/'.$offer->id)->with('status', 'Offer sent. '.$idea->owner->name.' was told.');
    }

    public function show(Request $request, IdeaOffer $offer): Response
    {
        $user = $this->user($request);
        $this->party($user, $offer);
        $idea = $offer->idea;
        $isBuyer = $offer->buyer_id === $user->id;

        return Inertia::render('idea-bank/offer', [
            'offer' => [
                'id' => $offer->id, 'idea' => ['slug' => $idea->slug, 'title' => $idea->title], 'deal' => $offer->deal, 'amount' => $offer->amount,
                // ★ Shown on every screen of the negotiation, before anyone signs.
                'commission' => IdeaBank::commission($offer->amount), 'commissionPercent' => IdeaBank::commissionPercent(),
                'terms' => $offer->terms, 'status' => $offer->status, 'statusLabel' => IdeaOffer::STATUSES[$offer->status] ?? $offer->status,
                'document' => $offer->legal_document_id, 'concludedOn' => $offer->concluded_at?->format('j M Y'),
                // S19.4 royalty terms and payment through escrow.
                'royaltyPercent' => $offer->royalty_percent !== null ? (float) $offer->royalty_percent : null, 'royaltyYears' => $offer->royalty_years,
                'escrow' => $offer->escrow_reference === null ? null : ['reference' => $offer->escrow_reference, 'toPay' => $offer->amount + (int) $offer->commission_amount,
                    'received' => $offer->funds_received_at?->format('j M Y'), 'released' => $offer->released_at?->format('j M Y'),
                    'buyerPaid' => $offer->buyer_paid_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
                    // S59 The deal's paperwork, as links for whoever may open each one.
                    'files' => array_filter([
                        'proof' => $offer->buyer_proof_document_id !== null && ($isBuyer || $user->can('staff')) ? '/idea-offers/'.$offer->id.'/files/proof' : null,
                        'receipt' => $offer->hq_receipt_document_id !== null ? '/idea-offers/'.$offer->id.'/files/receipt' : null,
                        'payout' => $offer->payout_proof_document_id !== null && ! $isBuyer ? '/idea-offers/'.$offer->id.'/files/payout' : null,
                        'invoice' => $offer->invoice_number !== null ? '/idea-offers/'.$offer->id.'/files/invoice' : null,
                        'certificate' => $offer->invoice_number !== null ? '/idea-offers/'.$offer->id.'/files/certificate' : null,
                    ]),
                    'invoiceNumber' => $offer->invoice_number,
                    'paidTo' => ! $isBuyer ? SellerBankAccount::mask($offer->seller_bank) : null,
                    'instructions' => Partners::active('escrow')?->payment_instructions],
            ],
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'role' => $offer->buyer_id === $user->id ? 'buyer' : 'innovator',
            'organisation' => $offer->organisation,
            'mentorDeclared' => $offer->mentor_declared_at !== null,
            'yourTurn' => $offer->waiting_on === $user->id,
            'buyer' => $offer->buyer->name,
            // S41d The negotiation as a conversation with a stage bar.
            'conversation' => Conversations::ideaDeal($offer, $offer->messages()->with('user:id,name')->get(), $user),
            'messages' => $offer->messages()->with('user:id,name')->get()->map(fn (IdeaOfferMessage $m): array => [
                'id' => $m->id, 'who' => $m->user_id === $user->id ? 'You' : $m->user->name, 'kind' => $m->kind, 'amount' => $m->amount, 'body' => $m->body,
                'at' => $m->created_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'),
            ])->values(),
        ]);
    }

    /**
     * S58 Issues 30 Dec: only HQ can mark the money received (it must show at the escrow partner first). The buyer can say
     * they have paid, so HQ knows to check, and both sides see it.
     */
    public function paid(Request $request, IdeaOffer $offer, Notifier $notifier, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($offer->buyer_id === $user->id && $offer->status === 'concluded', 403);
        // S59 Minutes of 30 Dec, point 4: the buyer uploads the proof of payment; HQ checks it.
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
            'proof' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
        ], ['proof.required' => 'Upload your proof of payment (the bank\'s PDF or a photo of the slip).', 'proof.mimes' => 'Upload a PDF, PNG or JPG.', 'proof.max' => 'The file can be up to 10 MB.']);
        /** @var UploadedFile $proof */
        $proof = $data['proof'];
        $offer->update(['buyer_paid_at' => now(), 'buyer_paid_note' => $data['note'] ?? null, 'buyer_proof_document_id' => $storage->store($proof, $offer, $user)->id]);
        foreach (User::role(['moderator', 'admin'])->get() as $staff) {
            $notifier->send($staff, Category::Ventures, 'Proof of payment to check: '.$offer->escrow_reference,
                $user->name.' uploaded proof of payment for "'.$offer->idea->title.'". Check it with the escrow partner, then complete the transaction.', '/admin/escrow#idea-sales', 'Open Escrow', urgent: true);
        }
        $notifier->send($offer->idea->owner, Category::Ventures, 'The buyer paid for "'.$offer->idea->title.'"',
            'They uploaded proof of payment. HQ now checks it with the escrow partner; you will be told when the transaction is completed.', '/idea-offers/'.$offer->id, 'Open the deal');

        return back()->with('status', 'Proof of payment sent. HQ checks it with the escrow partner and completes the transaction; you will be told.');
    }

    /**
     * S59 The deal's files, each for the people who should see it: the buyer's proof (buyer and HQ), HQ's receipt (both
     * sides and HQ), the payout slip (seller and HQ), the invoice and the completion certificate (both sides and HQ).
     */
    public function file(Request $request, IdeaOffer $offer, string $kind, DocumentStorage $storage): HttpResponse
    {
        $user = $this->user($request);
        $buyer = $offer->buyer_id === $user->id;
        $seller = $offer->idea->owner_id === $user->id;
        $staff = $user->can('staff');
        $allowed = match ($kind) {
            'proof' => $buyer || $staff, 'receipt', 'invoice', 'certificate' => $buyer || $seller || $staff, 'payout' => $seller || $staff, default => false,
        };
        abort_unless($allowed, 403);
        if (in_array($kind, ['invoice', 'certificate'], true)) {
            abort_if($offer->invoice_number === null, 404);
            $body = $kind === 'invoice' ? IdeaDealPaperwork::invoicePdf($offer) : IdeaDealPaperwork::certificatePdf($offer);
            $name = ($kind === 'invoice' ? $offer->invoice_number : 'Completion certificate '.$offer->escrow_reference).'.pdf';

            return response($body, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
        }
        $document = Document::find(match ($kind) {
            'proof' => $offer->buyer_proof_document_id, 'receipt' => $offer->hq_receipt_document_id, default => $offer->payout_proof_document_id
        });
        abort_if($document === null, 404);

        return $storage->download($document, $user);
    }

    public function respond(Request $request, IdeaOffer $offer, LegalSigning $signing, Notifier $notifier): RedirectResponse
    {
        $user = $this->user($request);
        $this->party($user, $offer);
        $data = $request->validate([
            'action' => ['required', Rule::in(['counter', 'accept', 'decline', 'withdraw', 'message'])],
            'amount' => ['required_if:action,counter', 'nullable', 'integer', 'min:100', 'max:1000000000'],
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
                appendix: self::appendix($offer));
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
        // S57 After an acceptance both sides go straight to the agreement: the one who accepted now, the other from the message.
        $accepted = $action === 'accept' && $offer->legal_document_id !== null;
        $notifier->send($other, Category::Ventures, $titles[$action], $data['body'] ?? null,
            $accepted ? '/documents/legal/'.$offer->legal_document_id : '/idea-offers/'.$offer->id, $accepted ? 'Sign the agreement' : 'Open the negotiation', urgent: $action === 'accept');

        if ($accepted) {
            return redirect('/documents/legal/'.$offer->legal_document_id)->with('status', 'Offer accepted. Sign the agreement with a one-time code.');
        }

        return back()->with('status', match ($action) {
            'counter' => 'Counter-offer sent. '.$other->name.' was told.',
            'decline' => 'Offer declined. '.$other->name.' was told.',
            'withdraw' => 'Offer withdrawn.',
            default => 'Message sent.',
        });
    }

    /** Royalty terms, escrow and any further terms the two sides agreed (S19.4). */
    private static function appendix(IdeaOffer $offer): ?string
    {
        $lines = [];
        if ($offer->deal === 'royalty') {
            $lines[] = 'Royalty: the buyer pays the innovator '.(float) $offer->royalty_percent.'% of the revenue from products or services based on the idea, '
                .'paid quarterly for '.$offer->royalty_years.' years, with a statement of that revenue each quarter.';
        }
        if ($offer->amount > 0) {
            $lines[] = 'Payment: the buyer pays the price and the platform commission into the escrow account with the reference shown in the app. '
                .'The idea is transferred, and the innovator paid, only once the funds are received.';
        }
        if ($offer->terms !== null) {
            $lines[] = "Further terms agreed:\n".$offer->terms;
        }

        return $lines === [] ? null : implode("\n\n", $lines);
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
