<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['exercise_id', 'reps', 'weight_kg', 'distance_m', 'duration_seconds'])]
class SessionSet extends Model
{
    protected function casts(): array
    {
        return [
            'weight_kg' => 'float',
        ];
    }

    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    // sets of the given workouts; $sessions stays a query, so this becomes one subquery, not a list of ids
    public function scopeInSessions(Builder $query, Builder $sessions): void
    {
        $query->whereIn('workout_session_id', (clone $sessions)->select('id'));
    }
}
