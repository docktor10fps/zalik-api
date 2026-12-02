<?php

namespace App\Services\Stats\Totals;

use Illuminate\Database\Eloquent\Builder;

final class SessionCountTotal implements StatsTotal
{
    public function calculate(Builder $sessions): int
    {
        return $sessions->count();
    }
}
