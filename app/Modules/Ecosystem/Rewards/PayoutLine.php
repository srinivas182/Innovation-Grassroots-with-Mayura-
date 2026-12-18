<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S22.4 One ambassador's payout in a run.
 *
 * @property int $id
 * @property int $payout_run_id
 * @property int $user_id
 * @property int $signups
 * @property int $courses
 * @property int $events
 * @property int $points
 * @property int $amount rand
 * @property bool $capped
 * @property string $method
 * @property string $status pending, held, sent, awaiting_eft, paid or failed
 * @property string|null $reference
 * @property string|null $note
 * @property Carbon|null $paid_at
 * @property-read User $user
 * @property-read PayoutRun $run
 */
class PayoutLine extends Model
{
    public const STATUSES = [
        'pending' => 'Waiting for approval', 'held' => 'Held by staff', 'sent' => 'Sent', 'awaiting_eft' => 'Approved: sponsor pays by EFT',
        'paid' => 'Paid', 'failed' => 'Could not be sent',
    ];

    protected $fillable = ['payout_run_id', 'user_id', 'signups', 'courses', 'events', 'points', 'amount', 'capped', 'method', 'status', 'reference', 'note', 'paid_at'];

    protected function casts(): array
    {
        return ['capped' => 'boolean', 'paid_at' => 'datetime', 'amount' => 'integer', 'points' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PayoutRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayoutRun::class, 'payout_run_id');
    }
}
