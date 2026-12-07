<?php

namespace App\Modules\Ventures\Enums;

enum DealType: string
{
    case Equity = 'equity';
    case Crowdfunding = 'crowdfunding';
    case ConvertibleNote = 'convertible_note';
    case RevenueShare = 'revenue_share';

    public function label(): string
    {
        return match ($this) {
            self::Equity => 'Equity',
            self::Crowdfunding => 'Crowdfunding round',
            self::ConvertibleNote => 'Convertible note',
            self::RevenueShare => 'Revenue share',
        };
    }

    /**
     * Validation rules for this deal type's terms.
     *
     * @return array<string, list<string>>
     */
    public function termRules(): array
    {
        return match ($this) {
            self::Equity => [
                'equity_percent' => ['required', 'numeric', 'min:0.1', 'max:49'],
                'pre_money_valuation' => ['required', 'integer', 'min:10000'],
            ],
            self::Crowdfunding => [
                'equity_percent' => ['required', 'numeric', 'min:0.1', 'max:49'],
                'minimum_ticket' => ['required', 'integer', 'min:100'],
            ],
            self::ConvertibleNote => [
                'discount_percent' => ['required', 'numeric', 'min:0', 'max:50'],
                'valuation_cap' => ['required', 'integer', 'min:10000'],
                'interest_percent' => ['required', 'numeric', 'min:0', 'max:30'],
                'maturity_months' => ['required', 'integer', 'min:6', 'max:60'],
            ],
            self::RevenueShare => [
                'revenue_share_percent' => ['required', 'numeric', 'min:1', 'max:20'],
                'repayment_cap_multiple' => ['required', 'numeric', 'min:1', 'max:5'],
            ],
        };
    }
}
