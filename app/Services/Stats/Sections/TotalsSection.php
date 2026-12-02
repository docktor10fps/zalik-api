<?php

namespace App\Services\Stats\Sections;

use App\Enums\StatsPeriodEnum;
use App\Enums\StatsTotalEnum;
use App\Models\User;
use App\Services\Stats\Totals\StatsTotal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

// every total for every period: { month: { sessions, sets, ... }, all_time: { ... } }
final class TotalsSection implements StatsSection
{
    public function forUser(User $user, CarbonInterface $now): array
    {
        $totals = [];

        foreach (StatsPeriodEnum::cases() as $period) {
            $totals[$period->value] = $this->forPeriod($user, $period->startsAt($now));
        }

        return $totals;
    }

    private function forPeriod(User $user, ?CarbonInterface $from): array
    {
        $sessions = $user->workoutSessions()
            ->getQuery()
            ->when($from, fn (Builder $query) => $query->where('started_at', '>=', $from->copy()->utc()));

        $totals = [];

        foreach (StatsTotalEnum::cases() as $total) {
            /** @var StatsTotal $calculator */
            $calculator = app($total->total());

            // a copy each, so one total narrowing the query does not change the next one
            $totals[$total->value] = $calculator->calculate(clone $sessions);
        }

        return $totals;
    }
}
