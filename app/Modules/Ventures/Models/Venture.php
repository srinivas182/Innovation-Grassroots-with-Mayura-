<?php

namespace App\Modules\Ventures\Models;

use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Enums\VentureStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A project or business built by a team. Minimal in Sprint 0; Team C extends it.
 *
 * @property int $id
 * @property int|null $team_id
 * @property string $name
 * @property string $slug
 * @property VentureStage $stage
 * @property string $status
 */
class Venture extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['team_id', 'name', 'slug', 'stage', 'sector', 'province', 'status'];

    protected function casts(): array
    {
        return ['stage' => VentureStage::class];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
