<?php

namespace App\Modules\Ventures\Enums;

enum VentureKind: string
{
    /** A student or team project working with a mentor. */
    case TeamProject = 'team_project';
    /** A registered business ready to meet investors and partners. */
    case MarketReady = 'market_ready';
}
