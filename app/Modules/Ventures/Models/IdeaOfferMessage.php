<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S8-C One step in a negotiation: an offer, a counter-offer, a message, an acceptance or a decline.
 *
 * @property int $id
 * @property int $idea_offer_id
 * @property int $user_id
 * @property string $kind
 * @property int|null $amount
 * @property string|null $body
 * @property Carbon $created_at
 * @property-read User $user
 */
class IdeaOfferMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['idea_offer_id', 'user_id', 'kind', 'amount', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
