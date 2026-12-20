<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Support\Licences;
use App\Modules\Platform\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A partner organisation: incubator, university, TVET college, school, NGO, SETA, ESD
 * programme, corporate, municipality, campus chapter, community hub or service provider.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $tagline
 * @property string|null $about
 * @property string|null $logo_path
 * @property OrganisationType $type
 * @property string|null $registration_number
 * @property string|null $province
 * @property string|null $website
 * @property string|null $contact_email
 * @property string $licence
 * @property string $licence_status
 * @property int|null $created_by
 * @property Carbon|null $verified_at
 * @property string|null $mentor_code
 * @property Carbon|null $created_at
 */
class Organisation extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = ['licence' => 'starter', 'licence_status' => 'pending_payment'];

    protected static function booted(): void
    {
        // QA E2E-07 Corporates and municipalities start on the Corporate challenge licence, not the support-organisation Starter.
        static::creating(function (Organisation $o): void {
            if ($o->licence === 'starter' && $o->licence_status !== 'active') {
                $o->licence = Licences::defaultFor($o->type);
            }
        });
    }

    protected $fillable = [
        'name', 'slug', 'tagline', 'about', 'logo_path', 'type', 'registration_number', 'province', 'website',
        'contact_email', 'licence', 'licence_status', 'created_by', 'verified_at', 'mentor_code',
    ];

    protected function casts(): array
    {
        return [
            'type' => OrganisationType::class,
            'verified_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<Programme, $this> */
    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class)->orderBy('name');
    }

    public function isAdmin(User $user): bool
    {
        return $this->members()->where('users.id', $user->id)->wherePivot('role', 'admin')->exists();
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
