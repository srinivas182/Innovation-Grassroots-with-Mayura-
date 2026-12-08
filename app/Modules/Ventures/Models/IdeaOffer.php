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
 * @property string $deal
 * @property int $amount
 * @property string|null $terms
 * @property string $status
 * @property int|null $waiting_on
 * @property int|null $legal_document_id
 * @property Carbon|null $concluded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Idea $idea
 * @property-read User $buyer
 * @property-read LegalDocument|null $document
 */
class IdeaOffer extends Model
{
    public const STATUSES = [
        'open' => 'Waiting for a reply', 'accepted' => 'Agreed: waiting for signatures', 'concluded' => 'Deal concluded',
        'declined' => 'Declined', 'withdrawn' => 'Withdrawn',
    ];

    protected $fillable = ['idea_id', 'buyer_id', 'deal', 'amount', 'terms', 'status', 'waiting_on', 'legal_document_id', 'concluded_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'concluded_at' => 'datetime'];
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
