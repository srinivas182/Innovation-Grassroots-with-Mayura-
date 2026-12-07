<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One item of a venture's supplier-readiness pack (S5-D2).
 *
 * @property int $id
 * @property int $venture_id
 * @property string $kind
 * @property string|null $reference
 * @property int|null $bbbee_level
 * @property int|null $document_id
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property Carbon|null $reminded_30_at
 * @property Carbon|null $reminded_7_at
 * @property Carbon|null $updated_at
 * @property-read Venture $venture
 * @property-read Document|null $document
 */
class SupplierDocument extends Model
{
    /**
     * What South African buyers ask for. "expires" items need an expiry date; "reference" is the number buyers check.
     *
     * @var array<string, array{label: string, hint: string, reference: string|null, expires: bool}>
     */
    public const KINDS = [
        'cipc' => ['label' => 'CIPC registration certificate', 'hint' => 'COR 14.3 or the CIPC disclosure certificate.', 'reference' => 'Registration number', 'expires' => false],
        'tax_pin' => ['label' => 'SARS tax compliance status PIN', 'hint' => 'From SARS eFiling. Buyers check the PIN online. Valid for up to 12 months.', 'reference' => 'Tax compliance PIN', 'expires' => true],
        'bbbee' => ['label' => 'B-BBEE certificate or sworn affidavit', 'hint' => 'EMEs and QSEs may use a sworn affidavit. Valid for 12 months.', 'reference' => null, 'expires' => true],
        'csd' => ['label' => 'Central Supplier Database (CSD) registration', 'hint' => 'The CSD summary report. Needed to sell to government.', 'reference' => 'CSD supplier number (MAAA…)', 'expires' => false],
        'bank_letter' => ['label' => 'Bank confirmation letter', 'hint' => 'Stamped by your bank, usually not older than three months.', 'reference' => null, 'expires' => true],
        'coida' => ['label' => 'COIDA letter of good standing', 'hint' => 'From the Compensation Fund (Department of Employment and Labour).', 'reference' => 'Registration number', 'expires' => true],
    ];

    public const REMIND_DAYS = [30, 7];

    protected $fillable = ['venture_id', 'kind', 'reference', 'bbbee_level', 'document_id', 'issued_on', 'expires_on', 'reminded_30_at', 'reminded_7_at'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'reminded_30_at' => 'datetime', 'reminded_7_at' => 'datetime', 'bbbee_level' => 'integer'];
    }

    public function isCurrent(): bool
    {
        return $this->document_id !== null && ($this->expires_on === null || ! $this->expires_on->endOfDay()->isPast());
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
