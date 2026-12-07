<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's tracked application to a funding programme.
 *
 * @property int $id
 * @property int $user_id
 * @property int $funding_programme_id
 * @property int|null $venture_id
 * @property string $status
 * @property list<string>|null $checklist_done
 * @property string|null $notes
 * @property Carbon|null $submitted_on
 * @property Carbon|null $deadline_alert_sent_at
 * @property-read FundingProgramme $programme
 * @property-read User $user
 */
class FundingApplication extends Model
{
    public const STATUSES = ['planning', 'preparing', 'submitted', 'successful', 'unsuccessful'];

    /** Statuses that still need a deadline reminder. */
    public const OPEN = ['planning', 'preparing'];

    protected $fillable = ['user_id', 'funding_programme_id', 'venture_id', 'status', 'checklist_done', 'notes', 'submitted_on', 'deadline_alert_sent_at'];

    protected function casts(): array
    {
        return ['checklist_done' => 'array', 'submitted_on' => 'date', 'deadline_alert_sent_at' => 'datetime'];
    }

    /** @return BelongsTo<FundingProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(FundingProgramme::class, 'funding_programme_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
