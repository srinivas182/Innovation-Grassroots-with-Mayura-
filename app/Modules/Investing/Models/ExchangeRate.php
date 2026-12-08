<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S9-C2 Rand for one unit of a currency on a day, from the daily feed or set by an administrator.
 *
 * @property int $id
 * @property string $currency
 * @property string $zar_per_unit
 * @property string $source
 * @property bool $manual
 * @property Carbon $as_of
 * @property int|null $set_by
 */
class ExchangeRate extends Model
{
    protected $fillable = ['currency', 'zar_per_unit', 'source', 'manual', 'as_of', 'set_by'];

    protected function casts(): array
    {
        return ['manual' => 'boolean', 'as_of' => 'date'];
    }
}
