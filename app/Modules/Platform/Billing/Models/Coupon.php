<?php

namespace App\Modules\Platform\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property int|null $percent_off
 * @property int|null $amount_off_cents
 * @property list<string>|null $plan_keys
 * @property int|null $max_redemptions
 * @property int $redemptions
 * @property Carbon|null $expires_at
 * @property bool $active
 */
class Coupon extends Model
{
    protected $fillable = ['code', 'description', 'percent_off', 'amount_off_cents', 'plan_keys', 'max_redemptions', 'redemptions', 'expires_at', 'active'];

    protected function casts(): array
    {
        return ['plan_keys' => 'array', 'expires_at' => 'datetime', 'active' => 'boolean'];
    }

    /** Why the coupon cannot be used for this plan, or null when it can. */
    public function problemFor(Plan $plan): ?string
    {
        return match (true) {
            ! $this->active => 'This code is no longer active.',
            $this->expires_at !== null && $this->expires_at->isPast() => 'This code has expired.',
            $this->max_redemptions !== null && $this->redemptions >= $this->max_redemptions => 'This code has been used up.',
            $this->plan_keys !== null && $this->plan_keys !== [] && ! in_array($plan->key, $this->plan_keys, true) => 'This code is not valid for this plan.',
            default => null,
        };
    }

    public function discountOn(int $cents): int
    {
        $off = $this->percent_off !== null ? (int) round($cents * $this->percent_off / 100) : (int) $this->amount_off_cents;

        return min($cents, max(0, $off));
    }
}
