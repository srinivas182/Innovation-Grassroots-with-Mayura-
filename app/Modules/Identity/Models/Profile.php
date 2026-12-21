<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $headline
 * @property string|null $bio
 * @property string|null $province
 * @property list<string>|null $languages
 * @property list<string>|null $interests
 * @property list<string>|null $skills
 * @property list<string>|null $expertise
 * @property list<string>|null $sectors
 * @property string|null $organisation_type
 * @property string|null $joined_as
 * @property int|null $campus_id
 * @property string|null $organisation_name
 * @property string|null $gender
 * @property string|null $country
 * @property string|null $region
 * @property string|null $municipality_code
 * @property string|null $city
 * @property string|null $suburb
 * @property string|null $street
 * @property string|null $postal_code
 * @property list<string>|null $assistance
 * @property string|null $idea_summary
 * @property array<string, string>|null $privacy
 * @property list<string>|null $completed_steps
 * @property Carbon|null $completed_at
 */
class Profile extends Model
{
    protected $fillable = [
        'user_id', 'headline', 'bio', 'province', 'languages', 'interests', 'skills', 'expertise', 'sectors',
        'organisation_type', 'organisation_name', 'joined_as', 'innovator_type', 'institution', 'campus_id', 'study_year', 'privacy', 'completed_steps', 'completed_at',
        // S25 Part B
        'gender', 'country', 'region', 'municipality_code', 'city', 'suburb', 'street', 'postal_code', 'assistance', 'idea_summary',
    ];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'interests' => 'array',
            'skills' => 'array',
            'expertise' => 'array',
            'sectors' => 'array',
            'assistance' => 'array',
            'privacy' => 'array',
            'completed_steps' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
