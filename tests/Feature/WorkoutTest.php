<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class WorkoutTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    public function test_guest_cannot_use_workouts(): void
    {
        $this->getJson('/api/workouts')->assertUnauthorized();
        $this->postJson('/api/workouts', [])->assertUnauthorized();
    }

    public function test_user_can_create_a_workout_with_ordered_exercises(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');
        $plank = $this->makeExercise(null, ['duration_seconds'], 'Plank');

        $this->postJson('/api/workouts', [
            'name'      => 'Leg day',
            'exercises' => [
                ['exercise_id' => $squat->id, 'planned_sets' => 4],
                ['exercise_id' => $plank->id, 'planned_sets' => 3],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('workout.name', 'Leg day')
            ->assertJsonCount(2, 'workout.exercises')
            ->assertJsonPath('workout.exercises.0.position', 1)
            ->assertJsonPath('workout.exercises.0.planned_sets', 4)
            ->assertJsonPath('workout.exercises.0.exercise.name', 'Squat')
            ->assertJsonPath('workout.exercises.1.position', 2)
            ->assertJsonPath('workout.exercises.1.exercise.name', 'Plank');

        $this->assertDatabaseHas('workouts', ['name' => 'Leg day', 'user_id' => $me->id]);
        $this->assertDatabaseCount('workout_exercises', 2);
    }

    public function test_workout_requires_a_name_and_at_least_one_exercise(): void
    {
        $this->signIn();

        $this->postJson('/api/workouts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'exercises']);

        $this->postJson('/api/workouts', ['name' => 'Empty', 'exercises' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exercises');
    }

    public function test_planned_sets_must_be_between_1_and_50(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me);

        foreach ([0, 51, -1, 'many'] as $invalid) {
            $this->postJson('/api/workouts', [
                'name'      => 'Bad',
                'exercises' => [['exercise_id' => $squat->id, 'planned_sets' => $invalid]],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('exercises.0.planned_sets');
        }

        foreach ([1, 50] as $valid) {
            $this->postJson('/api/workouts', [
                'name'      => "Ok {$valid}",
                'exercises' => [['exercise_id' => $squat->id, 'planned_sets' => $valid]],
            ])->assertCreated();
        }
    }

    public function test_workout_cannot_use_another_users_exercise(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $this->signIn();

        $this->postJson('/api/workouts', [
            'name'      => 'Sneaky',
            'exercises' => [['exercise_id' => $theirs->id, 'planned_sets' => 3]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exercises.0.exercise_id');

        $this->assertDatabaseCount('workouts', 0);
    }

    public function test_workout_cannot_use_a_nonexistent_exercise(): void
    {
        $this->signIn();

        $this->postJson('/api/workouts', [
            'name'      => 'Ghost',
            'exercises' => [['exercise_id' => 999999, 'planned_sets' => 3]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exercises.0.exercise_id');
    }

    public function test_index_returns_only_own_workouts(): void
    {
        $me = $this->signIn();
        $other = User::factory()->create();
        $squat = $this->makeExercise($me);
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $this->makeWorkout($me, 'Mine', [[$squat, 3]]);
        $this->makeWorkout($other, 'Not mine', [[$theirs, 3]]);

        $this->getJson('/api/workouts')
            ->assertOk()
            ->assertJsonCount(1, 'workouts')
            ->assertJsonPath('workouts.0.name', 'Mine')
            ->assertJsonPath('workouts.0.exercises.0.exercise.name', 'Squat');
    }

    public function test_user_can_view_own_workout(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me);
        $workout = $this->makeWorkout($me, 'Leg day', [[$squat, 5]]);

        $this->getJson("/api/workouts/{$workout->id}")
            ->assertOk()
            ->assertJsonPath('workout.id', $workout->id)
            ->assertJsonPath('workout.exercises.0.planned_sets', 5);
    }

    public function test_user_cannot_view_update_or_delete_someone_elses_workout(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $workout = $this->makeWorkout($other, 'Private', [[$theirs, 3]]);
        $me = $this->signIn();
        $mine = $this->makeExercise($me);

        $this->getJson("/api/workouts/{$workout->id}")->assertForbidden();
        $this->putJson("/api/workouts/{$workout->id}", [
            'name'      => 'Hijacked',
            'exercises' => [['exercise_id' => $mine->id, 'planned_sets' => 1]],
        ])->assertForbidden();
        $this->deleteJson("/api/workouts/{$workout->id}")->assertForbidden();

        $this->assertDatabaseHas('workouts', ['id' => $workout->id, 'name' => 'Private']);
    }

    public function test_update_replaces_the_list_of_exercises(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');
        $plank = $this->makeExercise($me, ['duration_seconds'], 'Plank');
        $workout = $this->makeWorkout($me, 'Old name', [[$squat, 3], [$plank, 3]]);

        $this->putJson("/api/workouts/{$workout->id}", [
            'name'      => 'New name',
            'exercises' => [['exercise_id' => $plank->id, 'planned_sets' => 2]],
        ])
            ->assertOk()
            ->assertJsonPath('workout.name', 'New name')
            ->assertJsonCount(1, 'workout.exercises')
            ->assertJsonPath('workout.exercises.0.exercise.name', 'Plank')
            ->assertJsonPath('workout.exercises.0.planned_sets', 2)
            ->assertJsonPath('workout.exercises.0.position', 1);

        $this->assertDatabaseCount('workout_exercises', 1);
    }

    public function test_user_can_delete_own_workout_but_keeps_finished_sessions(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me);
        $workout = $this->makeWorkout($me, 'Leg day', [[$squat, 3]]);
        $session = $me->workoutSessions()->create(['workout_id' => $workout->id, 'started_at' => now()]);

        $this->deleteJson("/api/workouts/{$workout->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Workout deleted');

        $this->assertSame(0, Workout::count());
        $this->assertDatabaseCount('workout_exercises', 0);
        $this->assertDatabaseHas('workout_sessions', ['id' => $session->id, 'workout_id' => null]);
    }

    public function test_missing_workout_returns_404(): void
    {
        $this->signIn();

        $this->getJson('/api/workouts/999999')->assertNotFound();
    }
}
