<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * S9-C1 A lead investor's syndicate for one venture. Set-up only, behind SYNDICATES_ENABLED,
 * which stays off until Phase 2.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $lead_id
 * @property int $target
 * @property int $minimum_ticket
 * @property string $carry_percent
 * @property string|null $terms
 * @property string $status
 */
class Syndicate extends Model
{
    protected $fillable = ['venture_id', 'lead_id', 'target', 'minimum_ticket', 'carry_percent', 'terms', 'status'];
}
