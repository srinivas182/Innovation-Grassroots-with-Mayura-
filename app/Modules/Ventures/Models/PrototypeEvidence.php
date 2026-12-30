<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S19.1 A step in building the prototype, shown on the venture passport. Self-reported until staff
 * have checked it (verified_at), and labelled that way to investors.
 *
 * @property int $id
 * @property int|null $venture_id
 * @property int|null $team_id
 * @property int $created_by
 * @property int $level
 * @property int $users_tested
 * @property string $summary
 * @property string|null $media_url
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property string|null $verification_note
 * @property Carbon $created_at
 */
class PrototypeEvidence extends Model
{
    protected $table = 'prototype_evidence';

    /** Plain readiness levels, in place of technology readiness levels most founders will not know. */
    public const LEVELS = [
        1 => 'Sketch or idea on paper',
        2 => 'Mock-up or model',
        3 => 'Working prototype',
        4 => 'Tested with real users',
        5 => 'Used by paying customers',
    ];

    protected $fillable = ['venture_id', 'team_id', 'created_by', 'level', 'users_tested', 'summary', 'media_url', 'verified_at', 'verified_by', 'verification_note'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'users_tested' => 'integer', 'verified_at' => 'datetime'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** What it belongs to, for staff lists: the venture, or the team before it has one. */
    public function ownerName(): string
    {
        return $this->venture->name ?? $this->team->name ?? 'Unknown';
    }

    public function label(): string
    {
        return self::LEVELS[$this->level] ?? 'Level '.$this->level;
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id, 'level' => $this->level, 'label' => $this->label(), 'usersTested' => $this->users_tested,
            'summary' => $this->summary, 'mediaUrl' => $this->media_url, 'verified' => $this->verified_at !== null,
            'verifiedOn' => $this->verified_at?->format('j M Y'), 'note' => $this->verification_note,
            'date' => $this->created_at->format('j M Y'),
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
