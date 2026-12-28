<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S8-C1 An idea registered in the Idea Bank. The teaser is public to buyers; the body is shown
 * only to the owner and to buyers who signed the NDA. Once registered, the text cannot change,
 * so the SHA-256 fingerprint keeps proving what was registered and when.
 *
 * @property int $id
 * @property int $owner_id
 * @property string $slug
 * @property string $title
 * @property string $teaser
 * @property string $body
 * @property string $sector
 * @property string $deal
 * @property string $readiness
 * @property int $interviews
 * @property int|null $asking_price
 * @property string|null $fingerprint
 * @property Carbon|null $registered_at
 * @property string $status
 * @property string|null $problem
 * @property string|null $ownership S55 own, team, licensed or employer_cleared
 * @property array<string, mixed>|null $declaration
 * @property int|null $proof_document_id
 * @property Carbon|null $proof_verified_at
 * @property int|null $proof_verified_by
 * @property string|null $listing_fee due, paid or covered
 * @property string|null $fee_note
 * @property Carbon|null $featured_until
 * @property int $views
 * @property Carbon|null $created_at
 * @property-read User $owner
 */
class Idea extends Model
{
    public const DEALS = ['sale' => 'Sale', 'licence' => 'Licence', 'either' => 'Sale or licence', 'royalty' => 'Royalty on sales', 'team' => 'Find me a team'];

    /** S19.4 How far the idea has gone; a further level earns a higher guidance price. */
    public const READINESS = ['idea' => 'Idea only', 'validated' => 'Validated with customer interviews', 'prototype' => 'Prototype built'];

    public const STATUSES = ['draft' => 'Draft', 'awaiting_fee' => 'Waiting for the listing fee', 'listed' => 'Listed', 'sold' => 'Sold', 'withdrawn' => 'Withdrawn'];

    /** S55 Who owns the idea, as the seller declares it. */
    public const OWNERSHIP = [
        'own' => 'It is my own idea',
        'team' => 'It belongs to my team, and they agree to sell it',
        'licensed' => 'I hold the rights through a written agreement',
        'employer_cleared' => 'I made it at work or university, and they confirmed in writing it is mine',
    ];

    protected $fillable = ['owner_id', 'slug', 'title', 'teaser', 'body', 'sector', 'deal', 'asking_price', 'fingerprint', 'registered_at', 'status', 'readiness', 'interviews', 'problem'];

    protected function casts(): array
    {
        return ['registered_at' => 'datetime', 'asking_price' => 'integer', 'interviews' => 'integer', 'declaration' => 'array', 'proof_verified_at' => 'datetime', 'featured_until' => 'datetime', 'views' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<IdeaOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(IdeaOffer::class);
    }

    /** The fingerprint of exactly what was registered: title, teaser and full text. */
    public function computeFingerprint(): string
    {
        return hash('sha256', $this->title."\n".$this->teaser."\n".$this->body);
    }

    public function isRegistered(): bool
    {
        return $this->registered_at !== null;
    }

    /** S55 Shelf: a pure idea, or a prototype. */
    public function isPrototype(): bool
    {
        return $this->readiness === 'prototype';
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }
}
