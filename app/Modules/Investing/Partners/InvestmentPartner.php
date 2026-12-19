<?php

namespace App\Modules\Investing\Partners;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A licensed partner the client works with (S12.1). Credentials are encrypted at rest and never sent
 * to the browser in full. "manual" partners are run from the partner's own portal, with staff recording
 * each step here; "tradesafe" connects through TradeSafe's API.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $driver
 * @property list<string> $roles
 * @property bool $enabled
 * @property string $mode
 * @property array<string, string>|null $credentials
 * @property string|null $fee_percent
 * @property int|null $fee_minimum
 * @property string|null $fee_note
 * @property string|null $regulator
 * @property string|null $licence_number
 * @property string|null $website
 * @property string|null $contact_email
 * @property string|null $payment_instructions
 * @property string|null $notes
 * @property int $sort
 * @property Carbon|null $licence_checked_on checked on the regulator's register (S18.1)
 * @property Carbon|null $contract_signed_on
 * @property Carbon|null $contract_expires_on
 * @property Carbon|null $test_passed_at
 * @property int|null $checks_by
 * @property string|null $status_note
 */
class InvestmentPartner extends Model
{
    public const ROLES = [
        'escrow' => 'Escrow: holds investors\' money until the round is verified',
        'intermediary' => 'Licensed intermediary for offers to investors',
        'nominee' => 'Nominee or SPV for syndicates and pooled clubs',
        'custody' => 'Custody of investors\' shares',
        'fica' => 'Investor FICA checks',
        'payouts' => 'Payouts: holds a sponsor\'s funds and pays ambassadors',
    ];

    public const DRIVERS = ['manual' => 'Manual (staff record each step)', 'tradesafe' => 'TradeSafe API'];

    /**
     * Credential and setting fields per driver: label, secret (masked in the back office), optional.
     * TradeSafe's enum values are agreed with TradeSafe for our account; the driver has defaults.
     */
    public const FIELDS = [
        'manual' => [],
        'tradesafe' => [
            'client_id' => ['Client ID', false, false],
            'client_secret' => ['Client secret', true, false],
            'agent_token' => ['Your TradeSafe token (agent)', false, false],
            'industry' => ['Industry value (default GENERAL_GOODS_SERVICES)', false, true],
            'fee_allocation' => ['Fee allocation value (default SELLER)', false, true],
            'workflow' => ['Workflow value (default STANDARD)', false, true],
            'milestone_workflow' => ['Milestone workflow value (default MILESTONE)', false, true],
            'agent_fee_type' => ['Agent fee type (default PERCENT)', false, true],
            'agent_fee_allocation' => ['Who pays the agent fee (default SELLER)', false, true],
            // S23.3 Ambassador payouts: each ambassador is a beneficiary with a fixed amount.
            'payout_beneficiary_role' => ['Payout beneficiary role (default BENEFICIARY_SUB_AGENT)', false, true],
            'payout_fee_type' => ['Payout fee type for a fixed amount (default FLAT)', false, true],
            'payout_fee_allocation' => ['Who pays the escrow fee on payouts (default BUYER, the sponsor)', false, true],
        ],
    ];

    protected $fillable = ['key', 'name', 'driver', 'roles', 'enabled', 'mode', 'credentials', 'fee_percent', 'fee_minimum', 'fee_note', 'regulator', 'licence_number', 'website', 'contact_email', 'payment_instructions', 'notes', 'sort', 'licence_checked_on', 'contract_signed_on', 'contract_expires_on', 'test_passed_at', 'checks_by', 'status_note'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'enabled' => 'boolean', 'credentials' => 'encrypted:array', 'fee_minimum' => 'integer', 'licence_checked_on' => 'date', 'contract_signed_on' => 'date', 'contract_expires_on' => 'date', 'test_passed_at' => 'datetime'];
    }

    public function credential(string $name): string
    {
        return (string) ($this->credentials[$name] ?? '');
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    public function offers(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function isConfigured(): bool
    {
        foreach (self::FIELDS[$this->driver] ?? [] as $field => [, , $optional]) {
            if (! $optional && $this->credential($field) === '') {
                return false;
            }
        }

        return true;
    }

    /** The partner's fee on an amount in rand, rounded up to whole rand. */
    public function feeOn(int $amount): int
    {
        $fee = (int) ceil($amount * (float) ($this->fee_percent ?? 0) / 100);

        return max($fee, (int) ($this->fee_minimum ?? 0));
    }

    /**
     * S18.1 What is still missing before this partner may take a role in production.
     *
     * @return list<string>
     */
    public function missingChecks(): array
    {
        return array_values(array_filter([
            blank($this->licence_number) || $this->licence_checked_on === null ? 'Licence number checked on the regulator\'s register' : null,
            $this->contract_signed_on === null ? 'Contract signed' : null,
            $this->contractExpired() ? 'Contract renewed (it expired on '.$this->contract_expires_on?->toFormattedDateString().')' : null,
            $this->test_passed_at === null ? ($this->driver === 'tradesafe' ? 'Connection test passed' : 'Test transaction completed in the partner\'s portal') : null,
        ]));
    }

    /** S22.3 An expired contract stops new payments through this partner. */
    public function contractExpired(): bool
    {
        return $this->contract_expires_on !== null && $this->contract_expires_on->lt(today());
    }

    /**
     * S22.3 The partner's own staff who use the partner portal.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'investment_partner_user')->withTimestamps();
    }

    public function readyForLive(): bool
    {
        return $this->missingChecks() === [];
    }
}
