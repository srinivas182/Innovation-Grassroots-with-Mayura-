<?php

namespace App\Modules\Platform\Legal\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A document made from a template version for one deal, signed in the app.
 *
 * @property int $id
 * @property int $legal_template_version_id
 * @property int|null $venture_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $title
 * @property string $body
 * @property string $body_hash
 * @property list<array{user_id: int, role: string}> $parties
 * @property string $status
 * @property int|null $signed_pdf_id
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property-read LegalTemplateVersion $version
 * @property-read Document|null $signedPdf
 * @property-read Collection<int, LegalSignature> $signatures
 */
class LegalDocument extends Model
{
    protected $fillable = ['legal_template_version_id', 'venture_id', 'subject_type', 'subject_id', 'title', 'body', 'body_hash', 'parties', 'status', 'signed_pdf_id', 'completed_at'];

    protected function casts(): array
    {
        return ['parties' => 'array', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<LegalTemplateVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(LegalTemplateVersion::class, 'legal_template_version_id');
    }

    /** @return HasMany<LegalSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(LegalSignature::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Document, $this> */
    public function signedPdf(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'signed_pdf_id');
    }

    public function isParty(User $user): bool
    {
        return in_array($user->id, array_column($this->parties, 'user_id'), true);
    }

    public function roleOf(User $user): ?string
    {
        foreach ($this->parties as $party) {
            if ($party['user_id'] === $user->id) {
                return $party['role'];
            }
        }

        return null;
    }

    public function hasSigned(User $user): bool
    {
        return $this->signatures()->where('user_id', $user->id)->exists();
    }
}
