<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $provider_profile_id
 * @property int $user_id
 * @property int|null $venture_id
 * @property string $need
 * @property string $status
 * @property int|null $amount
 * @property string|null $quote_note
 * @property Carbon|null $valid_until
 * @property Carbon|null $quoted_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property-read ProviderProfile $provider
 * @property-read User $user
 * @property-read Venture|null $venture
 * @property-read ProviderReview|null $review
 */
class QuoteRequest extends Model
{
    public const STATUSES = [
        'requested' => 'Waiting for a quote', 'quoted' => 'Quote received', 'accepted' => 'Accepted', 'declined' => 'Declined',
        'completed' => 'Work done', 'withdrawn' => 'Withdrawn',
    ];

    protected $fillable = ['provider_profile_id', 'user_id', 'venture_id', 'need', 'status', 'amount', 'quote_note', 'valid_until', 'quoted_at', 'accepted_at', 'completed_at'];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'quoted_at' => 'datetime', 'accepted_at' => 'datetime', 'completed_at' => 'datetime', 'amount' => 'integer'];
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_profile_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return HasOne<ProviderReview, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(ProviderReview::class);
    }
}
