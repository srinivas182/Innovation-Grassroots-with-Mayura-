<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S19.2 Money or paid services a mentor put into a team's prototype. Self-declared; staff mark it
 * receipts-verified after checking the receipt.
 *
 * @property int $id
 * @property int $mentor_id
 * @property int $team_id
 * @property string $category
 * @property int $amount
 * @property Carbon $spent_on
 * @property string $description
 * @property string|null $receipt_path
 * @property Carbon|null $verified_at
 * @property int|null $mentor_fund_id
 * @property int|null $verified_by
 */
class MentorInvestment extends Model
{
    public const CATEGORIES = ['cash' => 'Cash to the team', 'design' => 'Design', 'rnd' => 'Research and development', 'prototype' => 'Prototype materials and build',
        'legal' => 'Legal and registration', 'marketing' => 'Marketing', 'other' => 'Other'];

    protected $fillable = ['mentor_id', 'team_id', 'category', 'amount', 'spent_on', 'description', 'receipt_path', 'verified_at', 'verified_by', 'mentor_fund_id'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'verified_at' => 'datetime', 'amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return ['id' => $this->id, 'category' => self::CATEGORIES[$this->category] ?? $this->category, 'amount' => $this->amount,
            'spentOn' => $this->spent_on->format('j M Y'), 'description' => $this->description, 'hasReceipt' => $this->receipt_path !== null,
            'verified' => $this->verified_at !== null];
    }
}
