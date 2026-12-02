<?php

namespace App\Services\Stats\Sections;

use App\Models\User;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

// the heatmap: which days of the last year had workouts
final class ActivitySection implements StatsSection
{
    private const WEEKS = 52;

    public function forUser(User $user, CarbonInterface $now): array
    {
        // MONDAY is explicit because Carbon 3 takes the first day of the week from the locale
        $from = $now->copy()->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::WEEKS - 1);

        return [
            'from'  => $from->toDateString(),
            'today' => $now->toDateString(),
            'days'  => $this->days($user, $from),
        ];
    }

    // only days with a workout; grouped in PHP, so the database needs no timezone tables
    private function days(User $user, CarbonInterface $from): array
    {
        return $user->workoutSessions()
            ->where('started_at', '>=', $from->copy()->utc())
            ->withCount('sets')
            ->orderBy('started_at')
            ->get()
            ->groupBy(fn (WorkoutSession $session) => $session->started_at
                ->copy()
                ->setTimezone($from->getTimezone())
                ->toDateString())
            ->map(fn (Collection $sessions, string $date) => [
                'date'     => $date,
                'sessions' => $sessions->count(),
                'sets'     => $sessions->sum('sets_count'),
            ])
            ->values()
            ->all();
    }
}
