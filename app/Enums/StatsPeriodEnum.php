<?php

namespace App\Enums;

use Carbon\CarbonInterface;

// periods the totals are counted for; a new period is a new case and its start
enum StatsPeriodEnum: string
{
    case Month = 'month';
    case AllTime = 'all_time';

    // $now is in the user's timezone, so "this month" starts at their midnight; null means no lower bound
    public function startsAt(CarbonInterface $now): ?CarbonInterface
    {
        return match ($this) {
            self::Month   => $now->copy()->startOfMonth(),
            self::AllTime => null,
        };
    }
}
