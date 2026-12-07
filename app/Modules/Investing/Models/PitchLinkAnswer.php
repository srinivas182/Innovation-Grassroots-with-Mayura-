<?php

namespace App\Modules\Investing\Models;

use App\Modules\Platform\Models\ConflictDeclaration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The investor's answer, before opening a pitch, to "are you linked to this venture or its founders?".
 *
 * @property int $id
 * @property int $user_id
 * @property int $venture_id
 * @property bool $linked
 * @property int|null $conflict_declaration_id
 * @property Carbon $answered_at
 * @property-read ConflictDeclaration|null $declaration
 */
class PitchLinkAnswer extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'venture_id', 'linked', 'conflict_declaration_id', 'answered_at'];

    protected function casts(): array
    {
        return ['linked' => 'boolean', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<ConflictDeclaration, $this> */
    public function declaration(): BelongsTo
    {
        return $this->belongsTo(ConflictDeclaration::class, 'conflict_declaration_id');
    }
}
