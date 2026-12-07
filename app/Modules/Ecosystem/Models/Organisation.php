<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Platform\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Any organisation on the platform: incubator, university, TVET college, SETA,
 * ESD programme, corporate, municipality, community hub or service provider.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property OrganisationType $type
 * @property Carbon|null $verified_at
 */
class Organisation extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['name', 'slug', 'type', 'registration_number', 'province', 'website', 'verified_at'];

    protected function casts(): array
    {
        return [
            'type' => OrganisationType::class,
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }
}
