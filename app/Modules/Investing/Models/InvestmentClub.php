<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * S9-C1 An investment club: investors who pledge, propose ventures and vote together. Each member
 * still invests in their own name through the normal commitment; the club never holds money.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $invite_code
 * @property int|null $created_by
 */
class InvestmentClub extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'invite_code', 'created_by'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Current members.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'investment_club_members')->withPivot(['role', 'joined_at', 'left_at'])->wherePivotNull('left_at');
    }

    /** @return HasMany<ClubProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(ClubProposal::class, 'investment_club_id');
    }

    public function isMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    public function isChair(User $user): bool
    {
        return $this->members()->whereKey($user->id)->wherePivot('role', 'chair')->exists();
    }
}
