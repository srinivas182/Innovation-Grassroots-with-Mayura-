<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use App\Modules\Platform\Legal\Models\LegalDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S8-C An offer for an idea and its negotiation. Amounts are whole rand.
 *
 * @property int $id
 * @property int $idea_id
 * @property int $buyer_id
 * @property string|null $organisation S56 who the buyer acts for
 * @property Carbon|null $mentor_declared_at S56 the buyer declared they mentor the seller
 * @property string $deal
 * @property int $amount
 * @property string|null $terms
 * @property string $status
 * @property int|null $waiting_on
 * @property int|null $legal_document_id
 * @property Carbon|null $concluded_at
 * @property string|null $royalty_percent
 * @property int|null $royalty_years
 * @property string|null $commission_percent
 * @property int|null $commission_amount
 * @property string|null $escrow_reference
 * @property Carbon|null $funds_received_at
 * @property Carbon|null $buyer_paid_at
 * @property string|null $buyer_paid_note
 * @property Carbon|null $released_at
 * @property string|null $escrow_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Idea $idea
 * @property-read User $buyer
 * @property-read LegalDocument|null $document
 */
class IdeaOffer extends Model
{
    public const STATUSES = [
        'open' => 'Waiting for a reply', 'accepted' => 'Agreed: waiting for signatures', 'concluded' => 'Signed: waiting for payment into escrow',
        'transferred' => 'Paid and transferred', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn',
    ];

    protected $fillable = ['idea_id', 'buyer_id', 'organisation', 'mentor_declared_at', 'deal', 'amount', 'terms', 'status', 'waiting_on', 'legal_document_id', 'concluded_at',
        'royalty_percent', 'royalty_years', 'commission_percent', 'commission_amount', 'escrow_reference', 'funds_received_at', 'released_at', 'escrow_note', 'buyer_paid_at', 'buyer_paid_note'];

    protected function casts(): array
    {
        return ['mentor_declared_at' => 'datetime', 'amount' => 'integer', 'concluded_at' => 'datetime', 'commission_amount' => 'integer', 'royalty_years' => 'integer',
            'funds_received_at' => 'datetime', 'buyer_paid_at' => 'datetime', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<Idea, $this> */
    public function idea(): BelongsTo
    {
        return $this->belongsTo(Idea::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /** @return HasMany<IdeaOfferMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(IdeaOfferMessage::class)->orderBy('id');
    }
}
