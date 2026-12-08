<?php

namespace App\Modules\Investing\Listeners;

use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;

/** Keeps a commitment's status in step with its letter: signed by the investor, then by the founders. */
class UpdateCommitmentOnSigning
{
    public function handle(LegalDocumentSigned $event): void
    {
        $commitment = Commitment::with('venture')->where('legal_document_id', $event->document->id)->first();
        if ($commitment === null || ! $commitment->isActive()) {
            return;
        }
        $venture = $commitment->venture;

        if ($event->completed) {
            $commitment->update(['status' => 'countersigned']);
            app(Notifier::class)->send($commitment->user, Category::Funding, 'The founders of '.$venture->name.' countersigned your commitment',
                'You can withdraw until the round closes.', '/documents/legal/'.$event->document->id, 'See the letter');
            // S12.2 With an active escrow partner the investor now pays into escrow.
            app(Escrow::class)->open($commitment);

            return;
        }
        if ($event->signer->id === $commitment->user_id) {
            $commitment->update(['status' => 'signed']);
            foreach (ReviewNotifications::founders($venture) as $founder) {
                app(Notifier::class)->send($founder, Category::Funding, 'New commitment to '.$venture->name.': R'.number_format($commitment->amount, 0, '.', ' '),
                    'Countersign the commitment letter.', '/ventures/'.$venture->slug.'/investors', 'Open investor page', urgent: true);
            }
        }
    }
}
