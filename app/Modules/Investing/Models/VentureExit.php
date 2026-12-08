<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S7-C2 An exit the founders record and staff check before it shows on portfolios.
 *
 * @property int $id
 * @property int $venture_id
 * @property string $kind
 * @property Carbon $exit_on
 * @property int|null $value
 * @property string $details
 * @property string $status
 * @property int|null $recorded_by
 * @property int|null $checked_by
 * @property Carbon|null $checked_at
 * @property string|null $check_note
 * @property Carbon|null $created_at
 * @property-read Venture $venture
 * @property-read User|null $recorder
 */
class VentureExit extends Model
{
    public const KINDS = ['acquisition' => 'Acquired', 'buyback' => 'Shares bought back', 'secondary' => 'Shares sold to a new investor', 'listing' => 'Listed on an exchange', 'closed' => 'Closed down'];

    protected $fillable = ['venture_id', 'kind', 'exit_on', 'value', 'details', 'status', 'recorded_by', 'checked_by', 'checked_at', 'check_note'];

    protected function casts(): array
    {
        return ['exit_on' => 'date', 'checked_at' => 'datetime', 'value' => 'integer'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
