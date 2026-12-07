<?php

namespace App\Modules\Platform\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp message template, as registered with Meta (S6-A2).
 *
 * @property int $id
 * @property string $name
 * @property string $category
 * @property string $language
 * @property string $body
 * @property list<string> $params
 * @property string $status
 * @property string|null $meta_id
 * @property string|null $status_note
 * @property Carbon|null $updated_at
 */
class MessageTemplate extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted to Meta', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paused' => 'Paused by Meta'];

    public const CATEGORIES = ['utility' => 'Utility', 'authentication' => 'Authentication', 'marketing' => 'Marketing'];

    protected $fillable = ['name', 'category', 'language', 'body', 'params', 'status', 'meta_id', 'status_note'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }

    /**
     * The message as text, for the SMS fallback and the log.
     *
     * @param  array<string, mixed>  $values
     */
    public function render(array $values): string
    {
        $text = $this->body;
        foreach (array_values($this->params) as $i => $key) {
            $text = str_replace('{{'.($i + 1).'}}', (string) ($values[$key] ?? ''), $text);
        }

        return $text;
    }

    /**
     * Values in the order Meta expects.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public function ordered(array $values): array
    {
        return array_map(fn (string $key): string => (string) ($values[$key] ?? ''), array_values($this->params));
    }
}
