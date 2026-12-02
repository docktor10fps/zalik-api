<?php

namespace App\Services\Stats\Totals;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// only finished workouts have a length; the one still going is counted once it ends
final class TrainingTimeTotal implements StatsTotal
{
    public function calculate(Builder $sessions): int
    {
        return (int) $sessions
            ->whereNotNull('finished_at')
            ->sum(DB::raw('TIMESTAMPDIFF(SECOND, started_at, finished_at)'));
    }
}
