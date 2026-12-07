<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The investor's decision log for a pitch: every change is a new row (S6-C1).
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $decision
 * @property string|null $reason
 * @property string|null $comment
 * @property Carbon $created_at
 */
class InvestorDecision extends Model
{
    public const UPDATED_AT = null;

    public const DECISIONS = ['interested' => 'Interested', 'invest' => 'Want to invest', 'pass' => 'Pass'];

    /** ★ Pass reasons reach the founders without the investor's name. */
    public const PASS_REASONS = [
        'too_early' => 'Too early for me', 'team' => 'Team gaps', 'market' => 'Market too small or unclear', 'traction' => 'Not enough traction',
        'terms' => 'Terms or valuation', 'fit' => 'Outside my focus', 'other' => 'Another reason',
    ];

    protected $fillable = ['venture_id', 'user_id', 'decision', 'reason', 'comment'];

    /** @return array<int, string> user id => latest decision */
    public static function latestFor(int $ventureId): array
    {
        return self::where('venture_id', $ventureId)->orderBy('id')->get()->mapWithKeys(fn (self $d): array => [$d->user_id => $d->decision])->all();
    }
}
