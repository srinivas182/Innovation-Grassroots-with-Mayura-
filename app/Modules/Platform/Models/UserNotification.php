<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Notifications\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property Category $category
 * @property string $title
 * @property string|null $body
 * @property string|null $action_url
 * @property string|null $action_label
 * @property bool $urgent
 * @property list<string>|null $pending_channels
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class UserNotification extends Model
{
    protected $fillable = ['user_id', 'category', 'title', 'body', 'action_url', 'action_label', 'urgent', 'pending_channels', 'read_at'];

    protected function casts(): array
    {
        return ['category' => Category::class, 'urgent' => 'boolean', 'pending_channels' => 'array', 'read_at' => 'datetime'];
    }
}
