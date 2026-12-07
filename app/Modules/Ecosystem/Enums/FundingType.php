<?php

namespace App\Modules\Ecosystem\Enums;

enum FundingType: string
{
    case Grant = 'grant';
    case Loan = 'loan';
    case Equity = 'equity';
    case Blended = 'blended';
    case Competition = 'competition';
    case Training = 'training';

    public function label(): string
    {
        return match ($this) {
            self::Grant => 'Grant',
            self::Loan => 'Loan',
            self::Equity => 'Equity',
            self::Blended => 'Blended finance',
            self::Competition => 'Competition or prize',
            self::Training => 'Training grant',
        };
    }
}
