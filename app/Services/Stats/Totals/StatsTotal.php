<?php

namespace App\Services\Stats\Totals;

use Illuminate\Database\Eloquent\Builder;

interface StatsTotal
{
    // $sessions: the user's workouts in the period, a copy of its own that the total may narrow down further
    public function calculate(Builder $sessions): int|float;
}
