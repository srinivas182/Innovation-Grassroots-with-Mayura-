<?php

namespace App\Modules\Platform\Launch\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A problem a tester reported on staging (S11.1).
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $role
 * @property string|null $step
 * @property string $page
 * @property string $title
 * @property string|null $details
 * @property string $severity
 * @property string $status
 * @property string|null $browser
 * @property string|null $screenshot_path
 * @property string|null $staff_note
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 * @property-read User $user
 */
class UatReport extends Model
{
    public const SEVERITIES = ['blocker' => 'Blocker: cannot continue', 'major' => 'Major: wrong result or hard to use', 'minor' => 'Minor: wording, layout or polish'];

    public const STATUSES = ['open' => 'Open', 'fixing' => 'Being fixed', 'fixed' => 'Fixed', 'wontfix' => "Won't fix"];

    /** Problems that stop a role being signed off while they are open. */
    public const BLOCKING = ['blocker', 'major'];

    public const UNRESOLVED = ['open', 'fixing'];

    protected $fillable = ['user_id', 'role', 'step', 'page', 'title', 'details', 'severity', 'status', 'browser', 'screenshot_path', 'staff_note', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
