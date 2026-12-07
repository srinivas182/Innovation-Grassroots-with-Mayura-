<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One checklist line in a due-diligence review.
 *
 * @property int $id
 * @property int $venture_review_id
 * @property string $area
 * @property string $item_key
 * @property string $label
 * @property string $status
 * @property string|null $note
 */
class ReviewItem extends Model
{
    protected $fillable = ['venture_review_id', 'area', 'item_key', 'label', 'status', 'note'];

    public const STATUSES = ['pending', 'pass', 'concern', 'fail'];
}
