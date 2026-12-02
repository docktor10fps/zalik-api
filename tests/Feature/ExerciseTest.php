<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class ExerciseTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    public function test_guest_cannot_use_the_catalog(): void
    {
        $this->getJson('/api/exercises')->assertUnauthorized();
        $this->postJson('/api/exercises', [])->assertUnauthorized();
    }

    public function test_index_lists_global_and_own_exercises_by_name_but_not_other_users_ones(): void
    {
        $me = $this->signIn();
        $other = User::factory()->create();

        $this->makeExercise(null, ['reps'], 'Pull-up');
        $this->makeExercise($me, ['reps'], 'Zercher squat');
        $this->makeExercise($other, ['reps'], 'Secret move');

        $this->getJson('/api/exercises')
            ->assertOk()
            ->assertJsonCount(2, 'exercises')
            ->assertJsonPath('exercises.0.name', 'Pull-up')
            ->assertJsonPath('exercises.1.name', 'Zercher squat');
    }

    public function test_user_can_create_an_exercise(): void
    {
        $me = $this->signIn();

        $this->postJson('/api/exercises', [
            'name'        => 'Deadlift',
            'description' => 'Hip hinge with a barbell',
            'metrics'     => ['reps', 'weight_kg'],
        ])
            ->assertCreated()
            ->assertJsonPath('exercise.name', 'Deadlift')
            ->assertJsonPath('exercise.user_id', $me->id)
            ->assertJsonPath('exercise.metrics', ['reps', 'weight_kg']);

        $this->assertDatabaseHas('exercises', ['name' => 'Deadlift', 'user_id' => $me->id]);
    }

    public function test_description_is_optional(): void
    {
        $this->signIn();

        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => ['duration_seconds']])
            ->assertCreated()
            ->assertJsonPath('exercise.description', null);
    }

    public function test_creating_requires_a_name(): void
    {
        $this->signIn();

        $this->postJson('/api/exercises', ['metrics' => ['reps']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_creating_requires_at_least_one_metric(): void
    {
        $this->signIn();

        $this->postJson('/api/exercises', ['name' => 'Plank'])->assertUnprocessable()->assertJsonValidationErrors('metrics');
        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => []])->assertUnprocessable()->assertJsonValidationErrors('metrics');
    }

    public function test_creating_rejects_an_unknown_metric(): void
    {
        $this->signIn();

        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => ['speed']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('metrics.0');
    }

    public function test_creating_rejects_repeated_metrics(): void
    {
        $this->signIn();

        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => ['reps', 'reps']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('metrics.0');
    }

    public function test_names_are_unique_per_user(): void
    {
        $me = $this->signIn();
        $this->makeExercise($me, ['reps'], 'Plank');

        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => ['reps']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_two_users_may_use_the_same_exercise_name(): void
    {
        $other = User::factory()->create();
        $this->makeExercise($other, ['reps'], 'Plank');
        $this->signIn();

        $this->postJson('/api/exercises', ['name' => 'Plank', 'metrics' => ['reps']])->assertCreated();
    }

    public function test_user_can_rename_own_exercise_and_keep_its_name_on_save(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Plank');

        $this->putJson("/api/exercises/{$exercise->id}", ['name' => 'Plank', 'metrics' => ['reps']])->assertOk();
        $this->putJson("/api/exercises/{$exercise->id}", ['name' => 'Long plank', 'metrics' => ['reps']])
            ->assertOk()
            ->assertJsonPath('exercise.name', 'Long plank');

        $this->assertDatabaseHas('exercises', ['id' => $exercise->id, 'name' => 'Long plank']);
    }

    public function test_user_cannot_update_someone_elses_or_a_global_exercise(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $global = $this->makeExercise(null, ['reps'], 'Global');
        $this->signIn();

        $this->putJson("/api/exercises/{$theirs->id}", ['name' => 'Hacked', 'metrics' => ['reps']])->assertForbidden();
        $this->putJson("/api/exercises/{$global->id}", ['name' => 'Hacked', 'metrics' => ['reps']])->assertForbidden();

        $this->assertDatabaseHas('exercises', ['id' => $theirs->id, 'name' => 'Theirs']);
        $this->assertDatabaseHas('exercises', ['id' => $global->id, 'name' => 'Global']);
    }

    public function test_metrics_cannot_change_once_the_exercise_has_results(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Push-up');
        $this->makeSet($this->makeSession($me), $exercise, ['reps' => 10]);

        $this->putJson("/api/exercises/{$exercise->id}", ['name' => 'Push-up', 'metrics' => ['reps', 'weight_kg']])
            ->assertStatus(409);

        $this->assertSame(['reps'], $exercise->fresh()->metrics);
    }

    public function test_name_and_metric_order_can_change_even_when_the_exercise_has_results(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');
        $this->makeSet($this->makeSession($me), $exercise, ['reps' => 5, 'weight_kg' => 100]);

        $this->putJson("/api/exercises/{$exercise->id}", ['name' => 'Back squat', 'metrics' => ['weight_kg', 'reps']])
            ->assertOk()
            ->assertJsonPath('exercise.name', 'Back squat');
    }

    public function test_metrics_can_change_while_the_exercise_has_no_results(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Push-up');

        $this->putJson("/api/exercises/{$exercise->id}", ['name' => 'Push-up', 'metrics' => ['reps', 'weight_kg']])
            ->assertOk()
            ->assertJsonPath('exercise.metrics', ['reps', 'weight_kg']);
    }

    public function test_user_can_delete_an_unused_own_exercise(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Plank');

        $this->deleteJson("/api/exercises/{$exercise->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Exercise deleted');

        $this->assertDatabaseMissing('exercises', ['id' => $exercise->id]);
    }

    public function test_exercise_with_results_cannot_be_deleted(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Push-up');
        $this->makeSet($this->makeSession($me), $exercise, ['reps' => 10]);

        $this->deleteJson("/api/exercises/{$exercise->id}")->assertStatus(409);

        $this->assertDatabaseHas('exercises', ['id' => $exercise->id]);
    }

    public function test_exercise_used_in_a_workout_cannot_be_deleted(): void
    {
        $me = $this->signIn();
        $exercise = $this->makeExercise($me, ['reps'], 'Push-up');
        $this->makeWorkout($me, 'Home', [[$exercise, 3]]);

        $this->deleteJson("/api/exercises/{$exercise->id}")->assertStatus(409);

        $this->assertDatabaseHas('exercises', ['id' => $exercise->id]);
    }

    public function test_user_cannot_delete_someone_elses_exercise(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $this->signIn();

        $this->deleteJson("/api/exercises/{$theirs->id}")->assertForbidden();

        $this->assertDatabaseHas('exercises', ['id' => $theirs->id]);
    }

    public function test_missing_exercise_returns_404(): void
    {
        $this->signIn();

        $this->deleteJson('/api/exercises/999999')->assertNotFound();
    }

    public function test_admin_can_edit_and_delete_any_users_exercise(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeExercise($other, ['reps'], 'Theirs');
        $this->signIn($this->makeAdmin());

        $this->putJson("/api/exercises/{$theirs->id}", ['name' => 'Moderated', 'metrics' => ['reps']])
            ->assertOk()
            ->assertJsonPath('exercise.name', 'Moderated');

        $this->deleteJson("/api/exercises/{$theirs->id}")->assertOk();
        $this->assertSame(0, Exercise::count());
    }
}
