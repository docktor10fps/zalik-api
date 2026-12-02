<?php

namespace App\Services\Stats\Totals;

use App\Models\SessionSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// reps × weight over every set that has both; bodyweight sets add nothing here
final class LiftedVolumeTotal implements StatsTotal
{
    public function calculate(Builder $sessions): float
    {
        return round((float) SessionSet::query()->inSessions($sessions)->sum(DB::raw('reps * weight_kg')), 2);
    }
}
