<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A corporate or municipal challenge. Prizes are paid by the organisation directly; the platform never holds money.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $sponsor_organisation_id S61 who funds the prize
 * @property-read Organisation|null $sponsor
 * @property int|null $created_by
 * @property string $title
 * @property string $slug
 * @property string $summary
 * @property string $brief
 * @property string|null $sector
 * @property string $prize_description
 * @property int|null $prize_value
 * @property list<array{name: string, weight: int}> $criteria
 * @property list<string> $pathways
 * @property bool $nda_required
 * @property string|null $nda_text
 * @property Carbon $opens_at
 * @property Carbon $closes_at
 * @property Carbon|null $published_at
 * @property Carbon|null $winners_announced_at
 * @property-read Organisation $organisation
 * @property-read int|null $submissions_count
 */
class Challenge extends Model
{
    public const PATHWAYS = [
        'mentoring' => 'Mentoring from a vetted mentor',
        'pilot' => 'A paid pilot with the organisation',
        'showroom' => 'The investor showroom',
        'idea_bank' => 'The Idea Bank',
    ];

    protected $fillable = [
        'sponsor_organisation_id',
        'organisation_id', 'created_by', 'title', 'slug', 'summary', 'brief', 'sector', 'prize_description', 'prize_value', 'criteria', 'pathways',
        'nda_required', 'nda_text', 'opens_at', 'closes_at', 'published_at', 'winners_announced_at',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array', 'pathways' => 'array', 'nda_required' => 'boolean', 'prize_value' => 'integer',
            'opens_at' => 'datetime', 'closes_at' => 'datetime', 'published_at' => 'datetime', 'winners_announced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'sponsor_organisation_id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** draft, upcoming, open, judging or closed. */
    public function phase(): string
    {
        return match (true) {
            $this->published_at === null => 'draft',
            $this->winners_announced_at !== null => 'closed',
            now()->lt($this->opens_at) => 'upcoming',
            now()->lte($this->closes_at) => 'open',
            default => 'judging',
        };
    }

    public function isAdmin(User $user): bool
    {
        return $this->organisation->isAdmin($user) || $user->can('staff');
    }

    public function isJudge(User $user): bool
    {
        return $this->judges()->where('users.id', $user->id)->exists();
    }

    /** People who see submissions must accept the NDA first, when the challenge has one. */
    public function hasAcceptedNda(User $user): bool
    {
        return ! $this->nda_required || DB::table('challenge_nda_acceptances')->where('challenge_id', $this->id)->where('user_id', $user->id)->exists();
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<ChallengeSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(ChallengeSubmission::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function judges(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'challenge_judges')->withTimestamps();
    }
}
