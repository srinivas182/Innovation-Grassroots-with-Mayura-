<?php

namespace App\Modules\Ventures\Enums;

enum VentureStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Live = 'live';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review by HQ',
            self::Live => 'Live',
            self::Closed => 'Closed',
        };
    }
}
