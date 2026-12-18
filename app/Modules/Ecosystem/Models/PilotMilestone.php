<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $pilot_id
 * @property string $title
 * @property Carbon|null $due_on
 * @property int|null $payment
 * @property string|null $evidence
 * @property int|null $evidence_document_id
 * @property Carbon|null $submitted_at
 * @property int|null $signed_off_by
 * @property Carbon|null $signed_off_at
 * @property string|null $sign_off_note
 * @property int $position
 * @property-read Pilot $pilot
 * @property-read Document|null $evidenceDocument
 * @property-read User|null $signer
 */
class PilotMilestone extends Model
{
    protected $fillable = ['pilot_id', 'title', 'due_on', 'payment', 'evidence', 'evidence_document_id', 'submitted_at', 'signed_off_by', 'signed_off_at', 'sign_off_note', 'position'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'payment' => 'integer', 'submitted_at' => 'datetime', 'signed_off_at' => 'datetime'];
    }

    /** @return BelongsTo<Pilot, $this> */
    public function pilot(): BelongsTo
    {
        return $this->belongsTo(Pilot::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'evidence_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }
}
