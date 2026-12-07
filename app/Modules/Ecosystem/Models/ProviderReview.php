<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ★ A review, only from a founder whose quote was accepted.
 *
 * @property int $id
 * @property int $quote_request_id
 * @property int $provider_profile_id
 * @property int $user_id
 * @property int $rating
 * @property string|null $body
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class ProviderReview extends Model
{
    protected $fillable = ['quote_request_id', 'provider_profile_id', 'user_id', 'rating', 'body'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
