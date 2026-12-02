<?php

namespace App\Enums;

use App\Services\Stats\Sections\ActivitySection;
use App\Services\Stats\Sections\StatsSection;
use App\Services\Stats\Sections\TotalsSection;

// top-level blocks of GET /stats; records or streaks later are a new StatsSection class and a case here
enum StatsSectionEnum: string
{
    case Activity = 'activity';
    case Totals = 'totals';

    /** @return class-string<StatsSection> */
    public function section(): string
    {
        return match ($this) {
            self::Activity => ActivitySection::class,
            self::Totals   => TotalsSection::class,
        };
    }
}
