<?php

namespace App\Modules\Platform\Billing\Models;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $organisation_id
 * @property int $plan_id
 * @property string $status
 * @property string|null $payment_method
 * @property string|null $gateway_token
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property bool $cancel_at_period_end
 * @property Carbon|null $cancelled_at
 * @property int $failed_attempts
 * @property Carbon|null $next_retry_at
 * @property-read User $user
 * @property-read Plan $plan
 * @property-read Organisation|null $organisation
 * @property int|null $venture_id
 * @property-read Venture|null $venture
 */
class Subscription extends Model
{
    /** Retry a failed renewal this many days after the period ends, then expire. */
    public const RETRY_DAYS = [1, 3, 5];

    protected $fillable = [
        'user_id', 'organisation_id', 'venture_id', 'plan_id', 'status', 'payment_method', 'gateway_token', 'current_period_start', 'current_period_end',
        'cancel_at_period_end', 'cancelled_at', 'failed_attempts', 'next_retry_at',
    ];

    protected $hidden = ['gateway_token'];

    protected function casts(): array
    {
        return [
            'gateway_token' => 'encrypted', 'current_period_start' => 'datetime', 'current_period_end' => 'datetime',
            'cancel_at_period_end' => 'boolean', 'cancelled_at' => 'datetime', 'next_retry_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
