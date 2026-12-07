<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Looking for a co-founder" (S6-B1).
 *
 * @property int $id
 * @property int $user_id
 * @property bool $active
 * @property list<string> $skills
 * @property list<string> $looking_for
 * @property string $commitment
 * @property string $stage
 * @property string $pitch
 * @property list<string>|null $sectors
 * @property string|null $province
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class CofounderProfile extends Model
{
    public const SKILLS = [
        'software' => 'Software and tech', 'engineering' => 'Engineering', 'product' => 'Product and design', 'sales' => 'Sales',
        'marketing' => 'Marketing and social media', 'finance' => 'Finance and bookkeeping', 'operations' => 'Operations and logistics',
        'legal' => 'Legal and compliance', 'agriculture' => 'Farming and agriculture', 'manufacturing' => 'Making and manufacturing',
        'community' => 'Community and partnerships', 'fundraising' => 'Fundraising and grants',
    ];

    public const COMMITMENTS = ['full_time' => 'Full time', 'part_time' => 'Part time'];

    public const STAGES = ['idea' => 'I have an idea', 'venture' => 'I have a venture', 'open' => 'I want to join someone'];

    protected $fillable = ['user_id', 'active', 'skills', 'looking_for', 'commitment', 'stage', 'pitch', 'sectors', 'province'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'skills' => 'array', 'looking_for' => 'array', 'sectors' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ★ How well two people fit: complementary skills count most, then shared sectors and province.
     *
     * @return array{score: int, theyBring: list<string>, youBring: list<string>, sectors: list<string>, sameProvince: bool}
     */
    public function fit(self $other): array
    {
        $theyBring = array_values(array_intersect($other->skills, $this->looking_for));
        $youBring = array_values(array_intersect($this->skills, $other->looking_for));
        $sectors = array_values(array_intersect($this->sectors ?? [], $other->sectors ?? []));
        $sameProvince = $this->province !== null && $this->province === $other->province;

        return [
            'score' => 3 * count($theyBring) + 3 * count($youBring) + 2 * count($sectors) + ($sameProvince ? 2 : 0) + ($this->commitment === $other->commitment ? 1 : 0),
            'theyBring' => $theyBring, 'youBring' => $youBring, 'sectors' => $sectors, 'sameProvince' => $sameProvince,
        ];
    }
}
