<?php

namespace App\Services\Stats\Totals;

use App\Models\SessionSet;
use Illuminate\Database\Eloquent\Builder;

final class SetCountTotal implements StatsTotal
{
    public function calculate(Builder $sessions): int
    {
        return SessionSet::query()->inSessions($sessions)->count();
    }
}
