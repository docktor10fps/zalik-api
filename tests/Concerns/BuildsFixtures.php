<?php

namespace Tests\Concerns;

use App\Enums\FriendshipStatusEnum;
use App\Models\Exercise;
use App\Models\Friendship;
use App\Models\SessionSet;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Laravel\Sanctum\Sanctum;

/**
 * Small helpers that put rows into the database; the models have no factories except User.
 */
trait BuildsFixtures
{
    protected function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create();

        Sanctum::actingAs($user);

        return $user;
    }

    protected function makeAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    // $owner = null gives a global exercise from the shared catalog
    protected function makeExercise(?User $owner, array $metrics = ['reps', 'weight_kg'], string $name = 'Squat'): Exercise
    {
        $data = ['name' => $name, 'metrics' => $metrics];

        return $owner ? $owner->exercises()->create($data) : Exercise::create($data);
    }

    protected function makeSession(User $user, ?CarbonInterface $startedAt = null, ?CarbonInterface $finishedAt = null): WorkoutSession
    {
        return $user->workoutSessions()->create([
            'started_at'  => $startedAt ?? now(),
            'finished_at' => $finishedAt,
        ]);
    }

    protected function makeSet(WorkoutSession $session, Exercise $exercise, array $values): SessionSet
    {
        return $session->sets()->create(['exercise_id' => $exercise->id, ...$values]);
    }

    /** @param array<int, array{0: Exercise, 1: int}> $exercises pairs of [exercise, planned sets] */
    protected function makeWorkout(User $user, string $name, array $exercises): Workout
    {
        $workout = $user->workouts()->create(['name' => $name]);

        foreach (array_values($exercises) as $index => [$exercise, $plannedSets]) {
            $workout->workoutExercises()->create([
                'exercise_id'  => $exercise->id,
                'position'     => $index + 1,
                'planned_sets' => $plannedSets,
            ]);
        }

        return $workout;
    }

    protected function befriend(User $one, User $other): Friendship
    {
        return Friendship::create([
            'requester_id' => $one->id,
            'addressee_id' => $other->id,
            'status'       => FriendshipStatusEnum::Accepted,
            'accepted_at'  => now(),
        ]);
    }

    protected function makePendingRequest(User $from, User $to): Friendship
    {
        return Friendship::create([
            'requester_id' => $from->id,
            'addressee_id' => $to->id,
            'status'       => FriendshipStatusEnum::Pending,
        ]);
    }
}
