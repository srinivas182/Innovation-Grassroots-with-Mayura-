<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $lesson_id
 * @property string $prompt
 * @property list<string> $options
 * @property int $correct_option
 * @property string|null $explanation
 */
class QuizQuestion extends Model
{
    protected $fillable = ['lesson_id', 'position', 'prompt', 'options', 'correct_option', 'explanation'];

    /** The answer is never sent to the browser before the learner submits. */
    protected $hidden = ['correct_option', 'explanation'];

    protected function casts(): array
    {
        return ['options' => 'array', 'correct_option' => 'integer'];
    }
}
