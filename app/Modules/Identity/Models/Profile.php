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
 * @property string|null $organisation_name
 * @property array<string, string>|null $privacy
 * @property list<string>|null $completed_steps
 * @property Carbon|null $completed_at
 */
class Profile extends Model
{
    protected $fillable = [
        'user_id', 'headline', 'bio', 'province', 'languages', 'interests', 'skills', 'expertise', 'sectors',
        'organisation_type', 'organisation_name', 'innovator_type', 'institution', 'study_year', 'privacy', 'completed_steps', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'interests' => 'array',
            'skills' => 'array',
            'expertise' => 'array',
            'sectors' => 'array',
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
