<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S27 A university or TVET campus. One campus ambassador at a time: "pending" from sign-up until HQ verifies them,
 * then "active" with the campus chapter.
 *
 * @property int $id
 * @property string $institution
 * @property string $name
 * @property string $kind
 * @property string $province
 * @property string|null $town
 * @property int|null $campuses_expected
 * @property bool $active
 * @property int|null $organisation_id
 * @property int|null $ambassador_id
 * @property string|null $ambassador_status
 * @property Carbon|null $claimed_at
 * @property-read User|null $ambassador
 * @property-read Organisation|null $organisation
 */
class Campus extends Model
{
    public const KINDS = ['university' => 'University', 'tvet' => 'TVET college', 'private' => 'Private college'];

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    protected $fillable = ['institution', 'name', 'kind', 'province', 'town', 'campuses_expected', 'active', 'organisation_id', 'ambassador_id', 'ambassador_status', 'claimed_at'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'claimed_at' => 'datetime', 'campuses_expected' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function ambassador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ambassador_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function label(): string
    {
        return $this->institution.' · '.$this->name;
    }
}
