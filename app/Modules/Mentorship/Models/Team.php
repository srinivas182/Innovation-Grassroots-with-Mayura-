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

/**
 * A student on their own or a group of students working on one project.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int|null $organisation_id
 * @property int $created_by
 */
class Team extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['name', 'slug', 'organisation_id', 'created_by'];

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
}
