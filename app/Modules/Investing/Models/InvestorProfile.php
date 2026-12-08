<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $investor_type
 * @property string|null $entity_name
 * @property string|null $income_band
 * @property string|null $net_worth_band
 * @property string|null $experience
 * @property array<string, int>|null $quiz_answers
 * @property int|null $quiz_score
 * @property int|null $suggested_limit
 * @property string|null $source_of_funds
 * @property string|null $source_of_funds_detail
 * @property array<string, mixed>|null $conflicts
 * @property list<string>|null $sectors
 * @property list<string>|null $stages
 * @property list<string>|null $provinces
 * @property list<string>|null $deal_types
 * @property int|null $ticket_min
 * @property int|null $ticket_max
 * @property list<string>|null $impact_themes
 * @property string $plan
 * @property string|null $plan_period
 * @property string|null $payment_status
 * @property Carbon|null $plan_chosen_at
 * @property list<string>|null $completed_steps
 * @property Carbon|null $onboarded_at
 * @property bool $portfolio_public
 * @property bool $portfolio_amounts
 * @property bool $portfolio_stakes
 * @property int|null $goal_investments
 * @property int|null $goal_amount
 * @property list<string>|null $goal_sectors
 * @property string|null $residency
 * @property string|null $country
 * @property string|null $tax_residence
 * @property string $currency
 * @property Carbon|null $exchange_control_ack_at
 * @property string|null $investor_category sophisticated or everyday (S15.4)
 * @property list<string>|null $category_reasons
 * @property int|null $net_worth
 * @property list<int>|null $readiness_answers
 * @property Carbon|null $readiness_passed_at
 * @property-read User $user
 */
class InvestorProfile extends Model
{
    protected $attributes = ['plan' => 'free', 'currency' => 'ZAR'];

    protected $fillable = [
        'user_id', 'investor_type', 'entity_name', 'income_band', 'net_worth_band', 'experience', 'quiz_answers', 'quiz_score',
        'suggested_limit', 'source_of_funds', 'source_of_funds_detail', 'conflicts', 'sectors', 'stages', 'provinces', 'deal_types',
        'ticket_min', 'ticket_max', 'impact_themes', 'plan', 'plan_period', 'payment_status', 'plan_chosen_at', 'completed_steps', 'onboarded_at',
        'portfolio_public', 'portfolio_amounts', 'portfolio_stakes', 'goal_investments', 'goal_amount', 'goal_sectors',
        'residency', 'country', 'tax_residence', 'currency', 'exchange_control_ack_at',
        'investor_category', 'category_reasons', 'net_worth', 'readiness_answers', 'readiness_passed_at',
    ];

    protected function casts(): array
    {
        return [
            'quiz_answers' => 'array', 'conflicts' => 'array', 'sectors' => 'array', 'stages' => 'array', 'provinces' => 'array',
            'deal_types' => 'array', 'impact_themes' => 'array', 'completed_steps' => 'array',
            'plan_chosen_at' => 'datetime', 'onboarded_at' => 'datetime', 'portfolio_public' => 'boolean', 'portfolio_amounts' => 'boolean',
            'portfolio_stakes' => 'boolean', 'goal_sectors' => 'array', 'goal_investments' => 'integer', 'goal_amount' => 'integer',
            'exchange_control_ack_at' => 'datetime',
            'category_reasons' => 'array', 'readiness_answers' => 'array', 'net_worth' => 'integer', 'readiness_passed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isMember(): bool
    {
        return $this->plan === 'member';
    }
}
