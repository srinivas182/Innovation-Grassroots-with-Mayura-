<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A service provider's listing (S6-D1). Listed when staff checked the credentials and the
 * provider plan is active (which gives the service_provider role).
 *
 * @property int $id
 * @property int $user_id
 * @property string $business_name
 * @property string $slug
 * @property string $summary
 * @property list<string> $services
 * @property list<string> $specialisms
 * @property list<string>|null $provinces
 * @property bool $remote
 * @property string $price_guide
 * @property string|null $perk
 * @property string|null $website
 * @property string|null $professional_body
 * @property string|null $membership_number
 * @property int|null $proof_document_id
 * @property Carbon|null $submitted_at
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property string|null $review_note
 * @property-read User $user
 * @property-read Document|null $proof
 * @property float|string|null $reviews_avg_rating
 * @property int|null $reviews_count
 */
class ProviderProfile extends Model
{
    /** ★ South African specialisms founders look for. */
    public const SPECIALISMS = [
        'cipc' => 'Company registration (CIPC)', 'sars' => 'Tax and SARS', 'bookkeeping' => 'Bookkeeping and payroll', 'bbbee' => 'B-BBEE',
        'ip' => 'Trade marks, patents and IP', 'legal' => 'Contracts and legal', 'funding' => 'Funding applications', 'marketing' => 'Marketing',
        'design' => 'Design and branding', 'software' => 'Websites and software', 'hr' => 'HR and labour', 'compliance' => 'Licences and compliance (CSD, COIDA)',
    ];

    protected $fillable = [
        'user_id', 'business_name', 'slug', 'summary', 'services', 'specialisms', 'provinces', 'remote', 'price_guide', 'perk', 'website',
        'professional_body', 'membership_number', 'proof_document_id', 'submitted_at', 'verified_at', 'verified_by', 'review_note',
    ];

    protected function casts(): array
    {
        return ['services' => 'array', 'specialisms' => 'array', 'provinces' => 'array', 'remote' => 'boolean', 'submitted_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<ProviderProfile> $query */
    public function scopeListed(Builder $query): void
    {
        $query->whereNotNull('verified_at')->whereHas('user', fn ($u) => $u->role('service_provider'));
    }

    public function isListed(): bool
    {
        return $this->verified_at !== null && $this->user->hasRole('service_provider');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'proof_document_id');
    }

    /** @return HasMany<ProviderReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProviderReview::class);
    }

    /** @return HasMany<QuoteRequest, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(QuoteRequest::class);
    }
}
