<?php

namespace App\Modules\Investing\Fica;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An investor's FICA submission and the result the FICA partner gave (S12.3).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $partner_id
 * @property string $status
 * @property string $source_of_funds
 * @property string $source_details
 * @property string $proof_of_address_path
 * @property string|null $partner_reference
 * @property string|null $note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $expiry_reminded_at
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read InvestmentPartner|null $partner
 */
class FicaCheck extends Model
{
    protected $table = 'investor_fica_checks';

    public const SOURCES = [
        'salary' => 'Salary or wages', 'business' => 'Income from my business', 'savings' => 'Savings',
        'investments' => 'Returns on other investments', 'inheritance' => 'Inheritance or gift', 'sale' => 'Sale of property or another asset',
        'other' => 'Something else',
    ];

    public const STATUSES = ['submitted' => 'Being checked', 'more_info' => 'More information needed', 'verified' => 'Verified', 'failed' => 'Not approved'];

    public const VALID_MONTHS = 12;

    protected $fillable = ['user_id', 'partner_id', 'status', 'source_of_funds', 'source_details', 'proof_of_address_path', 'partner_reference', 'note', 'decided_by', 'decided_at', 'expires_at', 'expiry_reminded_at'];

    protected $hidden = ['proof_of_address_path'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'expires_at' => 'datetime', 'expiry_reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InvestmentPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(InvestmentPartner::class, 'partner_id');
    }

    public function isCurrent(): bool
    {
        return $this->status === 'verified' && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** Target: a decision within two working days of submission. */
    public function isOverdue(): bool
    {
        if ($this->status !== 'submitted') {
            return false;
        }
        $due = $this->created_at->copy();
        for ($added = 0; $added < 2;) {
            $due->addDay();
            if (! $due->isWeekend()) {
                $added++;
            }
        }

        return $due->isPast();
    }

    public static function latestFor(User $user): ?self
    {
        return self::where('user_id', $user->id)->latest('id')->first();
    }

    public static function current(User $user): bool
    {
        return self::where('user_id', $user->id)->where('status', 'verified')->where('expires_at', '>', now())->exists();
    }
}
