<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S55 One Idea Bank fee: a listing, a featured spot, or unlocks. Paid through an invoice, or covered by Grassroots Enterprise.
 *
 * @property int $id
 * @property int|null $invoice_id
 * @property int $user_id
 * @property int|null $idea_id
 * @property string $fee listing, featured_7, featured_30 or unlock
 * @property int $quantity
 * @property int $amount_cents
 * @property string $status due, paid or covered
 * @property string|null $covered_reason
 * @property Carbon|null $settled_at
 * @property Carbon $created_at
 * @property-read Idea|null $idea
 * @property-read User $user
 * @property-read Invoice|null $invoice
 */
class IdeaFee extends Model
{
    protected $fillable = ['invoice_id', 'user_id', 'idea_id', 'fee', 'quantity', 'amount_cents', 'status', 'covered_reason', 'settled_at'];

    protected function casts(): array
    {
        return ['settled_at' => 'datetime', 'amount_cents' => 'integer', 'quantity' => 'integer'];
    }

    /** @return BelongsTo<Idea, $this> */
    public function idea(): BelongsTo
    {
        return $this->belongsTo(Idea::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
