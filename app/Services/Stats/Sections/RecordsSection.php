<?php

namespace App\Services\Stats\Sections;

use App\Enums\ExerciseMetricEnum;
use App\Http\Resources\SessionSetResource;
use App\Models\Exercise;
use App\Models\SessionSet;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// the best set of every exercise the user has done, the freshest records first
final class RecordsSection implements StatsSection
{
    public function forUser(User $user, CarbonInterface $now): array
    {
        $sessions = $user->workoutSessions()->getQuery();

        return Exercise::query()
            ->whereHas('sessionSets', fn (Builder $query) => $query->inSessions($sessions))
            ->get()
            ->groupBy(fn (Exercise $exercise) => $exercise->recordMetric()->value)
            ->flatMap(fn (Collection $exercises, string $metric) => $this->bestSets(
                $sessions,
                ExerciseMetricEnum::from($metric),
                $exercises->pluck('id')->all(),
            ))
            ->sortByDesc(fn (SessionSet $set) => $set->workoutSession->started_at->timestamp)
            ->map(fn (SessionSet $set) => [
                'metric'             => $set->exercise->recordMetric()->value,
                'achieved_at'        => $set->workoutSession->started_at,
                'workout_session_id' => $set->workout_session_id,
                'set'                => SessionSetResource::make($set),
            ])
            ->values()
            ->all();
    }

    // one query per metric, not per exercise: rank each exercise's sets by that metric and keep the top one;
    // on a tie the earlier set wins, because that is when the record was first reached
    private function bestSets(Builder $sessions, ExerciseMetricEnum $metric, array $exerciseIds): Collection
    {
        // the column name comes from the enum, never from the request, so it is safe to put into SQL
        $ranked = SessionSet::query()
            ->inSessions($sessions)
            ->whereIn('exercise_id', $exerciseIds)
            ->select('session_sets.*')
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY exercise_id ORDER BY {$metric->value} DESC, id) AS place");

        return SessionSet::query()
            ->fromSub($ranked, 'session_sets')
            ->where('place', 1)
            ->with(['exercise', 'workoutSession'])
            ->get();
    }
}
