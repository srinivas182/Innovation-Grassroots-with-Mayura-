<?php

namespace App\Modules\Platform\Billing\Models;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An invoice for a plan. Seller and buyer details are copied in, so a printed invoice never changes later.
 *
 * @property int $id
 * @property string|null $number
 * @property string $reference
 * @property int $user_id
 * @property int|null $organisation_id
 * @property int|null $subscription_id
 * @property int|null $plan_id
 * @property int|null $coupon_id
 * @property string $kind
 * @property string $description
 * @property int $price_cents
 * @property int $discount_cents
 * @property int $subtotal_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property string $vat_rate
 * @property bool $vat_registered
 * @property array<string, mixed> $seller
 * @property array<string, mixed> $buyer
 * @property string $status
 * @property string|null $payment_method
 * @property int|null $proof_document_id
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property Carbon $due_at
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read Plan|null $plan
 * @property-read Subscription|null $subscription
 * @property-read Organisation|null $organisation
 */
class Invoice extends Model
{
    protected $fillable = [
        'number', 'reference', 'user_id', 'organisation_id', 'subscription_id', 'plan_id', 'coupon_id', 'kind', 'description', 'price_cents',
        'discount_cents', 'subtotal_cents', 'vat_cents', 'total_cents', 'vat_rate', 'vat_registered', 'seller', 'buyer', 'status',
        'payment_method', 'proof_document_id', 'period_start', 'period_end', 'due_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'seller' => 'array', 'buyer' => 'array', 'vat_registered' => 'boolean', 'vat_rate' => 'decimal:2',
            'price_cents' => 'integer', 'discount_cents' => 'integer', 'subtotal_cents' => 'integer', 'vat_cents' => 'integer', 'total_cents' => 'integer',
            'period_start' => 'datetime', 'period_end' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** Amount as the gateways expect it: rands with two decimals. */
    public function amount(): string
    {
        return number_format($this->total_cents / 100, 2, '.', '');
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

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
