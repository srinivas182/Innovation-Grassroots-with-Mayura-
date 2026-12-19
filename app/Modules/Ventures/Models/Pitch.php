<?php

namespace App\Modules\Ventures\Models;

use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Enums\DealType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $venture_id
 * @property string|null $story
 * @property string|null $problem
 * @property string|null $solution
 * @property string|null $market
 * @property string|null $business_model
 * @property string|null $team
 * @property string|null $traction
 * @property DealType|null $deal_type
 * @property int|null $amount
 * @property array<string, int|float>|null $terms
 * @property list<array{label: string, amount: int}>|null $use_of_funds
 * @property int|null $deck_document_id
 * @property list<string>|null $videos
 * @property string $status
 * @property Carbon|null $ready_at
 * @property int|null $mentor_approved_by
 * @property Carbon|null $mentor_approved_at
 * @property string|null $mentor_note
 * @property Carbon|null $approval_requested_at
 * @property Carbon|null $diaspora_showcase_at
 * @property-read Venture $venture
 * @property-read Document|null $deck
 */
class Pitch extends Model
{
    use Auditable;

    public const SECTIONS = [
        'story' => 'Your story',
        'problem' => 'Problem',
        'solution' => 'Solution',
        'market' => 'Market',
        'business_model' => 'Business model',
        'team' => 'Team',
        'traction' => 'Traction',
    ];

    /** QA GE-043 Headings as investors and other readers see a listing ("Your story" is how founders are asked for it). */
    public const READER_LABELS = ['story' => 'The founders\' story'];

    public const MAX_VIDEOS = 3;

    protected $fillable = [
        'venture_id', 'story', 'problem', 'solution', 'market', 'business_model', 'team', 'traction', 'deal_type',
        'amount', 'terms', 'use_of_funds', 'deck_document_id', 'videos', 'status', 'ready_at',
        'mentor_approved_by', 'mentor_approved_at', 'mentor_note', 'approval_requested_at', 'diaspora_showcase_at',
    ];

    protected function casts(): array
    {
        return ['deal_type' => DealType::class, 'terms' => 'array', 'use_of_funds' => 'array', 'videos' => 'array', 'ready_at' => 'datetime', 'mentor_approved_at' => 'datetime', 'approval_requested_at' => 'datetime', 'diaspora_showcase_at' => 'datetime'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function deck(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'deck_document_id');
    }

    public function completedSections(): int
    {
        return collect(array_keys(self::SECTIONS))->filter(fn (string $s): bool => filled($this->{$s}))->count();
    }

    public function hasDeal(): bool
    {
        return $this->deal_type !== null && $this->amount !== null && filled($this->terms) && filled($this->use_of_funds);
    }
}
