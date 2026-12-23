<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S44 A fund that backs a group of mentors. The funder is an organisation (optionally one of its departments) or an
 * individual. Any stake a funded mentor earns under the agreed terms is held in the funder's name (see StakeHolder).
 *
 * @property int $id
 * @property string $funder_kind
 * @property int|null $organisation_id
 * @property string|null $department
 * @property int $owner_id
 * @property string $name
 * @property string $purpose
 * @property int $pledged
 * @property string $status
 * @property Carbon|null $created_at
 * @property-read Organisation|null $organisation
 * @property-read User $owner
 */
class MentorFund extends Model
{
    protected $fillable = ['funder_kind', 'organisation_id', 'department', 'owner_id', 'name', 'purpose', 'pledged', 'status'];

    protected function casts(): array
    {
        return ['pledged' => 'integer'];
    }

    /** The name the stake and the reports go under: "Organisation (Department)" or the individual. */
    public function funderName(): string
    {
        if ($this->funder_kind === 'organisation' && $this->organisation !== null) {
            return $this->organisation->name.($this->department ? ' ('.$this->department.')' : '');
        }

        return $this->owner->name;
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<MentorFundMentor, $this> */
    public function mentors(): HasMany
    {
        return $this->hasMany(MentorFundMentor::class);
    }

    /** @return HasMany<MentorInvestment, $this> */
    public function spends(): HasMany
    {
        return $this->hasMany(MentorInvestment::class);
    }
}
