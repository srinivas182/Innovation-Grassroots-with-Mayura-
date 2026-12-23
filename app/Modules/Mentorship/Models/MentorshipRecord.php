<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S43 An issued Mentorship Record PDF. The code on its QR opens a public page that confirms the record is genuine
 * and shows only what it is safe to show (names, dates, counts and the fingerprint), never amounts, bank or contact details.
 *
 * @property int $id
 * @property int $mentorship_id
 * @property string $code
 * @property string $content_hash
 * @property array{team: string, mentor: string, since: string, items: int, signed: int, sessions: int, hours: float, milestones: int} $summary
 * @property int|null $document_id
 * @property int $issued_by
 * @property Carbon $issued_at
 * @property-read Mentorship $mentorship
 * @property-read Document|null $document
 * @property-read User $issuer
 */
class MentorshipRecord extends Model
{
    public $timestamps = false;

    protected $fillable = ['mentorship_id', 'code', 'content_hash', 'summary', 'document_id', 'issued_by', 'issued_at'];

    protected function casts(): array
    {
        return ['summary' => 'array', 'issued_at' => 'datetime'];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
