<?php

namespace App\Enums;

use App\Services\Stats\Sections\ActivitySection;
use App\Services\Stats\Sections\RecordsSection;
use App\Services\Stats\Sections\StatsSection;
use App\Services\Stats\Sections\TotalsSection;

// top-level blocks of GET /stats; a new block (streaks, say) is a new StatsSection class and a case here
enum StatsSectionEnum: string
{
    case Activity = 'activity';
    case Totals = 'totals';
    case Records = 'records';

    /** @return class-string<StatsSection> */
    public function section(): string
    {
        return match ($this) {
            self::Activity => ActivitySection::class,
            self::Totals   => TotalsSection::class,
            self::Records  => RecordsSection::class,
        };
    }
}
