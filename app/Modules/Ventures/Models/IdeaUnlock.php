<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S8-C2 A buyer's unlock of one idea: the full text shows once the NDA is signed.
 *
 * @property int $id
 * @property int $idea_id
 * @property int $buyer_id
 * @property int|null $legal_document_id
 * @property Carbon|null $signed_at
 * @property Carbon|null $created_at
 * @property-read Idea $idea
 * @property-read User $buyer
 */
class IdeaUnlock extends Model
{
    protected $fillable = ['idea_id', 'buyer_id', 'legal_document_id', 'signed_at', 'used_credit'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'used_credit' => 'boolean'];
    }

    /** @return BelongsTo<Idea, $this> */
    public function idea(): BelongsTo
    {
        return $this->belongsTo(Idea::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }
}
