<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A student on their own or a group of students working on one project.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $invite_code
 * @property string|null $description
 * @property string|null $sector
 * @property string|null $province
 * @property string|null $stage
 * @property list<string>|null $languages
 * @property int|null $organisation_id
 * @property int $created_by
 * @property Carbon|null $mentor_investment_shared_at
 */
class Team extends Model
{
    use Auditable, SoftDeletes;

    public const MAX_MEMBERS = 8;

    protected $fillable = ['name', 'slug', 'invite_code', 'description', 'sector', 'province', 'stage', 'languages', 'organisation_id', 'created_by', 'mentor_investment_shared_at'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'mentor_investment_shared_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members')->withPivot(['role', 'joined_at'])->withTimestamps();
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<Venture, $this> */
    public function ventures(): HasMany
    {
        return $this->hasMany(Venture::class);
    }

    /** @return HasMany<MentorshipRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(MentorshipRequest::class);
    }

    /** @return HasMany<Mentorship, $this> */
    public function mentorships(): HasMany
    {
        return $this->hasMany(Mentorship::class);
    }

    /** @return HasMany<TeamGoal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(TeamGoal::class)->orderBy('due_on');
    }

    public function activeMentorship(): ?Mentorship
    {
        return $this->mentorships()->where('status', 'active')->latest('id')->first();
    }

    public function isMember(User $user): bool
    {
        return $this->members()->where('users.id', $user->id)->exists();
    }

    public function isLead(User $user): bool
    {
        return $this->members()->where('users.id', $user->id)->wherePivot('role', 'lead')->exists();
    }

    public static function newInviteCode(): string
    {
        do {
            $code = Str::upper(Str::random(6));
            $code = strtr($code, ['0' => 'X', 'O' => 'Y', '1' => 'Z', 'I' => 'W', 'L' => 'K']);
        } while (self::where('invite_code', $code)->exists());

        return $code;
    }
}
