<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question from an investor to the founders (S6-C1). Shared questions and their answers
 * show to every investor in the pitch, without the asker's name.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $body
 * @property bool $shared
 * @property string|null $answer
 * @property int|null $answered_by
 * @property Carbon|null $answered_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Venture $venture
 */
class InvestorQuestion extends Model
{
    protected $fillable = ['venture_id', 'user_id', 'body', 'shared', 'answer', 'answered_by', 'answered_at'];

    protected function casts(): array
    {
        return ['shared' => 'boolean', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
