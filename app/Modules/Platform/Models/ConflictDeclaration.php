<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A declared conflict of interest. Withdrawn declarations are kept for the record.
 *
 * @property int $id
 * @property int $user_id
 * @property string $subject_type
 * @property int|null $subject_id
 * @property string $subject_label
 * @property string $relationship
 * @property string|null $details
 * @property Carbon|null $withdrawn_at
 * @property Carbon $created_at
 * @property-read User $user
 */
class ConflictDeclaration extends Model
{
    public const SUBJECTS = ['venture' => 'Venture', 'team' => 'Team', 'organisation' => 'Organisation', 'person' => 'Person'];

    public const RELATIONSHIPS = [
        'family' => 'Family member or partner', 'financial' => 'Financial interest or shareholding',
        'employment' => 'Employer, employee or contractor', 'mentor' => 'Mentor or adviser outside the platform', 'other' => 'Other',
    ];

    protected $fillable = ['user_id', 'subject_type', 'subject_id', 'subject_label', 'relationship', 'details', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['withdrawn_at' => 'datetime'];
    }

    /**
     * @param  Builder<ConflictDeclaration>  $query
     * @return Builder<ConflictDeclaration>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
