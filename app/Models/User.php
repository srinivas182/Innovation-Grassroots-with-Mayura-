<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Mentorship\Models\Team;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $mobile
 * @property Carbon|null $mobile_verified_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $date_of_birth
 * @property AccountStatus $status
 * @property string|null $active_role
 * @property bool $two_step_enabled
 * @property bool $low_data_mode
 * @property list<string>|null $welcomed_roles
 * @property string $preferred_channel
 * @property array<string, list<string>>|null $notification_channels
 * @property bool $quiet_hours
 * @property bool $daily_digest
 * @property Carbon|null $last_digest_at
 * @property string|null $suspension_reason
 * @property Carbon|null $suspended_at
 * @property int|null $referred_by
 * @property-read User|null $referrer
 * @property-read Collection<int, SocialAccount> $socialAccounts
 * @property int|null $referred_organisation_id
 * @property int|null $assisted_by
 * @property int|null $assisted_organisation_id
 * @property Carbon|null $password_set_at
 * @property string|null $referral_ip
 * @property string|null $referral_flag
 * @property Carbon|null $referral_reviewed_at
 * @property Carbon|null $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'referred_by', 'referred_organisation_id', 'assisted_by', 'assisted_organisation_id', 'password_set_at', 'referral_ip', 'referral_flag', 'referral_reviewed_at',
        'name',
        'email',
        'password',
        'mobile',
        'mobile_verified_at',
        'verified_at',
        'date_of_birth',
        'status',
        'active_role',
        'two_step_enabled',
        'low_data_mode',
        'preferred_channel',
        'notification_channels',
        'quiet_hours',
        'daily_digest',
        'last_digest_at',
        'invitation_code',
        'terms_accepted_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mobile_verified_at' => 'datetime',
            'verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'password_set_at' => 'datetime',
            'referral_reviewed_at' => 'datetime',
            'status' => AccountStatus::class,
            'two_step_enabled' => 'boolean',
            'low_data_mode' => 'boolean',
            'welcomed_roles' => 'array',
            'notification_channels' => 'array',
            'quiet_hours' => 'boolean',
            'daily_digest' => 'boolean',
            'last_digest_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * S20 Google and Facebook accounts linked for sign-in.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members')->withPivot(['role', 'joined_at'])->withTimestamps();
    }

    /** @return BelongsToMany<Organisation, $this> */
    public function organisations(): BelongsToMany
    {
        return $this->belongsToMany(Organisation::class)->withPivot('role')->withTimestamps();
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        return array_values($this->getRoleNames()->all());
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    /**
     * S8-D1 Whoever's referral link this person used.
     *
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }
}
