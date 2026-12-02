<?php

namespace App\Services\Stats\Totals;

use App\Models\SessionSet;
use Illuminate\Database\Eloquent\Builder;

final class DistanceTotal implements StatsTotal
{
    public function calculate(Builder $sessions): int
    {
        return (int) SessionSet::query()->inSessions($sessions)->sum('distance_m');
    }
}
