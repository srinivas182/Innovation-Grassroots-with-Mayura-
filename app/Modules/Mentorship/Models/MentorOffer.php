<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S19.2 What a mentor puts in and asks in return, published before teams apply (like a published
 * standard deal), so students and innovators can compare mentors before they choose.
 *
 * @property int $id
 * @property int $mentor_id
 * @property string $kind
 * @property int $hours_per_month
 * @property int|null $cash_min
 * @property int|null $cash_max
 * @property list<string>|null $services
 * @property string $ask
 * @property string|null $equity_percent
 * @property string|null $revenue_share_percent
 * @property int|null $revenue_share_cap
 * @property int|null $vesting_months
 * @property int|null $support_months
 * @property string|null $notes
 * @property Carbon|null $published_at
 */
class MentorOffer extends Model
{
    public const KINDS = ['adviser' => 'Adviser (time and advice)', 'builder' => 'Builder (invests time and money to build the prototype)'];

    public const SERVICES = ['design' => 'Design', 'rnd' => 'Research and development', 'prototype' => 'Building the prototype', 'legal' => 'Legal and registration',
        'marketing' => 'Marketing and sales', 'finance' => 'Finance and fundraising', 'workspace' => 'Workspace or equipment'];

    public const ASKS = ['none' => 'Nothing in return', 'equity' => 'Shares, only if the venture goes to market', 'revenue_share' => 'A capped share of revenue'];

    protected $fillable = ['mentor_id', 'kind', 'hours_per_month', 'cash_min', 'cash_max', 'services', 'ask', 'equity_percent', 'revenue_share_percent',
        'revenue_share_cap', 'vesting_months', 'notes', 'published_at', 'support_months'];

    protected function casts(): array
    {
        return ['services' => 'array', 'published_at' => 'datetime', 'hours_per_month' => 'integer', 'cash_min' => 'integer', 'cash_max' => 'integer',
            'revenue_share_cap' => 'integer', 'vesting_months' => 'integer', 'support_months' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** Asks for shares or revenue: needs a guardian's approval for an under-18 applicant. */
    public function asksForSomething(): bool
    {
        return $this->ask !== 'none';
    }

    /**
     * The terms a team accepts when it applies, kept with the application.
     *
     * @return array<string, mixed>
     */
    public function terms(): array
    {
        return [
            'kind' => $this->kind, 'hoursPerMonth' => $this->hours_per_month, 'supportMonths' => $this->support_months, 'cashMin' => $this->cash_min, 'cashMax' => $this->cash_max,
            'services' => array_map(fn (string $s): string => self::SERVICES[$s] ?? $s, $this->services ?? []),
            'ask' => $this->ask, 'askLabel' => self::ASKS[$this->ask] ?? $this->ask,
            'equityPercent' => $this->equity_percent !== null ? (float) $this->equity_percent : null,
            'revenueSharePercent' => $this->revenue_share_percent !== null ? (float) $this->revenue_share_percent : null,
            'revenueShareCap' => $this->revenue_share_cap, 'vestingMonths' => $this->vesting_months, 'notes' => $this->notes,
            'summary' => $this->summary(),
        ];
    }

    /** One plain sentence, for cards and the application form. */
    public function summary(): string
    {
        $in = $this->hours_per_month.' hours a month'.($this->support_months !== null ? ' for '.$this->support_months.' months' : '');
        if ($this->cash_max !== null && $this->cash_max > 0) {
            $in .= ', R'.number_format((int) $this->cash_min, 0, '.', ' ').'–R'.number_format($this->cash_max, 0, '.', ' ').' towards the prototype';
        }
        $ask = match ($this->ask) {
            'equity' => (float) $this->equity_percent.'% of the shares if the venture goes to market, vesting over '.$this->vesting_months.' months',
            'revenue_share' => (float) $this->revenue_share_percent.'% of revenue up to R'.number_format((int) $this->revenue_share_cap, 0, '.', ' '),
            default => 'nothing in return',
        };

        return "Puts in {$in}. Asks {$ask}.";
    }
}
