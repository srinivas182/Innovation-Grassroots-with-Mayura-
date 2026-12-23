<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Public mentor profile: bio, capacity, weekly availability and focus.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $home_organisation_id
 * @property string|null $headline
 * @property string|null $bio
 * @property int $capacity
 * @property array<string, list<string>>|null $availability
 * @property list<string>|null $languages
 * @property list<string>|null $sectors
 * @property list<string>|null $stages
 * @property list<string>|null $expertise
 * @property string|null $province
 * @property string|null $meeting_link
 * @property-read User $user
 * @property Carbon|null $listed_announced_at
 */
class MentorProfile extends Model
{
    /** QA GE-001 The public portfolio is keyed by the profile id, not the user id. */
    public static function urlForUser(int $userId): string
    {
        $id = self::where('user_id', $userId)->value('id');

        return $id === null ? '/mentors' : '/mentors/'.$id;
    }

    protected $fillable = ['user_id', 'headline', 'bio', 'capacity', 'availability', 'languages', 'sectors', 'stages', 'expertise', 'province', 'meeting_link', 'home_organisation_id'];

    protected function casts(): array
    {
        return ['listed_announced_at' => 'datetime', 'availability' => 'array', 'languages' => 'array', 'sectors' => 'array', 'stages' => 'array', 'expertise' => 'array', 'capacity' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isComplete(): bool
    {
        return filled($this->bio) && filled($this->languages) && filled($this->sectors) && filled($this->availability);
    }
}
