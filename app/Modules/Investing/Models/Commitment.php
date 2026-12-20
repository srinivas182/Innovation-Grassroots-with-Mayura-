<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An investor's commitment to a round, signed with a commitment letter (S6-C1). No money moves
 * through the platform; escrow with a licensed partner is Phase 2.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property int $amount
 * @property string $status
 * @property int|null $legal_document_id
 * @property int|null $round_id
 * @property int|null $syndicate_id backing through a syndicate (S14)
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Venture $venture
 * @property-read LegalDocument|null $document
 */
class Commitment extends Model
{
    public const STATUSES = [
        'awaiting_signature' => 'Waiting for your signature', 'signed' => 'Waiting for the founders', 'countersigned' => 'Signed by both',
        'withdrawn' => 'Withdrawn', 'closed' => 'In the closed round',
    ];

    public const ESCROW = 'Commitments are recorded here. Payment opens once a licensed escrow partner is connected; until then no money is paid through the platform.';

    /** What investors and founders are told about where the money goes (S12.2). */
    public static function escrowNote(): string
    {
        $partner = Partners::active('escrow');

        return $partner === null ? self::ESCROW
            : 'Investors pay '.$partner->name.', a licensed escrow partner, which holds the money until our team verifies the round. The platform never holds investors\' money. '
                .'The venture pays the escrow fee and a '.rtrim(rtrim(number_format(DealSettings::all()['success_fee_percent'], 2, '.', ''), '0'), '.').'% success fee from the money released; investors pay only the amount they commit.';
    }

    protected $fillable = ['venture_id', 'user_id', 'amount', 'status', 'legal_document_id', 'round_id', 'withdrawn_at', 'syndicate_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'withdrawn_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['awaiting_signature', 'signed', 'countersigned'], true);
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

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
