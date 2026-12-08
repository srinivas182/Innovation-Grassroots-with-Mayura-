<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An optional advisor agreement between a mentor and a venture (S7-B2). Advisory shares
 * create a conflict declaration, so the mentor cannot approve that venture's pitch.
 *
 * @property int $id
 * @property int $mentor_id
 * @property int $venture_id
 * @property string $equity_percent
 * @property int $hours_per_month
 * @property int $term_months
 * @property int|null $legal_document_id
 * @property int|null $conflict_declaration_id
 * @property string $status
 * @property Carbon|null $created_at
 * @property-read User $mentor
 * @property-read Venture $venture
 */
class AdvisorAgreement extends Model
{
    protected $fillable = ['mentor_id', 'venture_id', 'equity_percent', 'hours_per_month', 'term_months', 'legal_document_id', 'conflict_declaration_id', 'status'];

    public function hasEquity(): bool
    {
        return (float) $this->equity_percent > 0;
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
