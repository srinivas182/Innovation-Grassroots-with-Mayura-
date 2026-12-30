<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S60 A venture's application to an incubation intake.
 *
 * @property int $id
 * @property int $incubation_intake_id
 * @property int $venture_id
 * @property int|null $applied_by
 * @property string $motivation
 * @property string $status applied|accepted|declined|withdrawn
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read IncubationIntake $intake
 * @property-read Venture $venture
 */
class IncubationApplication extends Model
{
    public const STATUSES = ['applied' => 'Applied: waiting for the incubator', 'accepted' => 'Accepted', 'declined' => 'Not accepted this time', 'withdrawn' => 'Withdrawn'];

    protected $fillable = ['incubation_intake_id', 'venture_id', 'applied_by', 'motivation', 'status', 'decision_note', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<IncubationIntake, $this> */
    public function intake(): BelongsTo
    {
        return $this->belongsTo(IncubationIntake::class, 'incubation_intake_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
