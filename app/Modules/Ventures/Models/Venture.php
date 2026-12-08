<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Enums\VentureStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A team project or a registered business.
 *
 * @property int $id
 * @property int|null $team_id
 * @property int|null $created_by
 * @property VentureKind $kind
 * @property string $name
 * @property string $slug
 * @property string|null $tagline
 * @property string|null $description
 * @property string|null $legal_name
 * @property string|null $cipc_number
 * @property Carbon|null $founded_on
 * @property string|null $website
 * @property bool $nda_required
 * @property string|null $nda_text
 * @property VentureStage $stage
 * @property string|null $sector
 * @property string|null $province
 * @property VentureStatus $status
 * @property Carbon|null $submitted_at
 * @property Carbon|null $listed_at
 * @property Carbon|null $listing_fee_paid_at
 * @property Carbon|null $listing_fee_waived_at
 * @property string|null $escrow_token payout account at the escrow partner (S12.2)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Venture extends Model
{
    use Auditable, SoftDeletes;

    /** Folders every venture's data room starts with. */
    public const DEFAULT_FOLDERS = ['Company', 'Financial', 'Legal', 'Intellectual property', 'Team'];

    protected $fillable = [
        'team_id', 'created_by', 'kind', 'name', 'slug', 'tagline', 'description', 'legal_name', 'cipc_number',
        'founded_on', 'website', 'nda_required', 'nda_text', 'stage', 'sector', 'province', 'status', 'submitted_at', 'listed_at', 'listing_fee_paid_at', 'listing_fee_waived_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => VentureKind::class,
            'stage' => VentureStage::class,
            'status' => VentureStatus::class,
            'founded_on' => 'date',
            'nda_required' => 'boolean',
            'submitted_at' => 'datetime',
            'listed_at' => 'datetime', 'listing_fee_paid_at' => 'datetime', 'listing_fee_waived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<VentureReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(VentureReview::class)->latest('id');
    }

    public function activeReview(): ?VentureReview
    {
        return $this->reviews()->whereIn('status', VentureReview::ACTIVE)->first();
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<VenturePerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(VenturePerson::class)->orderBy('id');
    }

    /** @return HasOne<Pitch, $this> */
    public function pitch(): HasOne
    {
        return $this->hasOne(Pitch::class);
    }

    public function ndaHash(): string
    {
        return hash('sha256', (string) $this->nda_text);
    }

    /** @return HasMany<DataRoomFolder, $this> */
    public function folders(): HasMany
    {
        return $this->hasMany(DataRoomFolder::class)->orderBy('position');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** Founders may edit; for team projects, every team member counts as a founder. */
    public function isFounder(User $user): bool
    {
        if ($this->created_by === $user->id) {
            return true;
        }

        if ($this->people()->where('user_id', $user->id)->where('is_founder', true)->exists()) {
            return true;
        }

        return $this->team_id !== null && $this->team()->whereHas('members', fn ($q) => $q->where('users.id', $user->id))->exists();
    }
}
