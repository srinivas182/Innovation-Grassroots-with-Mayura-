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
 * @property Carbon|null $market_access_at S54 HQ let a direct business reach investors
 * @property string|null $market_access_note
 * @property Carbon|null $listing_fee_paid_at
 * @property Carbon|null $listing_fee_waived_at
 * @property string|null $escrow_token payout account at the escrow partner (S12.2)
 * @property string|null $bbbee_level S23.4 reporting only
 * @property float|null $black_ownership
 * @property float|null $black_women_ownership
 * @property float|null $black_youth_ownership
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Venture extends Model
{
    use Auditable, SoftDeletes;

    /** Folders every venture's data room starts with. */
    public const DEFAULT_FOLDERS = ['Company', 'Financial', 'Legal', 'Intellectual property', 'Team'];

    /** S64 Mohit 31 Dec, point 8: folders that need at least one document before the venture goes to HQ. */
    public const REQUIRED_FOLDERS = ['Company', 'Financial', 'Legal', 'Intellectual property'];

    /**
     * The required folders that still have no document.
     *
     * @return list<string>
     */
    public function missingRequiredFolders(): array
    {
        $filled = Document::where('documentable_type', $this->getMorphClass())->where('documentable_id', $this->id)
            ->join('data_room_folders', 'data_room_folders.id', '=', 'documents.folder_id')
            ->distinct()->pluck('data_room_folders.name')->all();

        return array_values(array_diff(self::REQUIRED_FOLDERS, $filled));
    }

    /** QA GE-006 Every venture has the default data-room folders, however it was created (imports and demo data included). */
    public function ensureDefaultFolders(): void
    {
        $existing = $this->folders()->pluck('name')->all();
        foreach (self::DEFAULT_FOLDERS as $i => $name) {
            if (! in_array($name, $existing, true)) {
                $this->folders()->create(['name' => $name, 'position' => $i + 1, 'is_default' => true]);
            }
        }
    }

    protected $fillable = [
        'team_id', 'created_by', 'kind', 'market_access_at', 'market_access_note', 'name', 'slug', 'tagline', 'description', 'legal_name', 'cipc_number',
        'founded_on', 'website', 'nda_required', 'nda_text', 'stage', 'sector', 'province', 'status', 'submitted_at', 'listed_at', 'listing_fee_paid_at', 'listing_fee_waived_at',
        'bbbee_level', 'black_ownership', 'black_women_ownership', 'black_youth_ownership',
    ];

    /** S23.4 Never serialised to the browser by accident: the B-BBEE profile is for reports only. */
    protected $hidden = ['bbbee_level', 'black_ownership', 'black_women_ownership', 'black_youth_ownership'];

    /** S23.4 B-BBEE levels a venture can give (reporting only, never shown publicly). */
    public const BBBEE_LEVELS = ['1' => 'Level 1', '2' => 'Level 2', '3' => 'Level 3', '4' => 'Level 4', '5' => 'Level 5', '6' => 'Level 6', '7' => 'Level 7', '8' => 'Level 8',
        'non_compliant' => 'Non-compliant', 'unknown' => 'Not sure yet'];

    protected function casts(): array
    {
        return [
            'kind' => VentureKind::class,
            'stage' => VentureStage::class,
            'status' => VentureStatus::class,
            'founded_on' => 'date',
            'nda_required' => 'boolean',
            'black_ownership' => 'float', 'black_women_ownership' => 'float', 'black_youth_ownership' => 'float',
            'submitted_at' => 'datetime',
            'listed_at' => 'datetime', 'market_access_at' => 'datetime', 'listing_fee_paid_at' => 'datetime', 'listing_fee_waived_at' => 'datetime',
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

    /** S68 HQ approved the venture; it waits only for the listing package before investors see it. */
    public function awaitingListingFee(): bool
    {
        return $this->status === VentureStatus::InReview && Pitch::where('venture_id', $this->id)->where('status', 'awaiting_fee')->exists();
    }

    /** S68 What the founder sees as the venture's status ("In review by HQ" was shown even after HQ approved). */
    public function statusLabel(): string
    {
        return $this->awaitingListingFee() ? 'Approved by HQ · pay the listing package' : $this->status->label();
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
