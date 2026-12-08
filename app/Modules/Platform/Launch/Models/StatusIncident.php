<?php

namespace App\Modules\Platform\Launch\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An incident staff post on the public status page (S11.3).
 *
 * @property int $id
 * @property string $title
 * @property string $component
 * @property string $impact
 * @property string $body
 * @property Carbon $started_at
 * @property Carbon|null $resolved_at
 */
class StatusIncident extends Model
{
    public const COMPONENTS = [
        'website' => 'Website and app',
        'messages' => 'WhatsApp, SMS and email',
        'payments' => 'Payments',
        'video' => 'Video sessions',
        'documents' => 'Documents and data rooms',
    ];

    public const IMPACTS = ['minor' => 'Slow or partly working', 'major' => 'Not working for some people', 'outage' => 'Not working'];

    protected $fillable = ['title', 'component', 'impact', 'body', 'created_by', 'started_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
