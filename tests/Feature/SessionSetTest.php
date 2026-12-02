<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class SessionSetTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private User $me;
    private WorkoutSession $session;
    private Exercise $squat;     // reps + weight
    private Exercise $plank;     // duration only
    private Exercise $run;       // distance + duration

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = $this->signIn();
        $this->session = $this->makeSession($this->me);
        $this->squat = $this->makeExercise($this->me, ['reps', 'weight_kg'], 'Squat');
        $this->plank = $this->makeExercise(null, ['duration_seconds'], 'Plank');
        $this->run = $this->makeExercise($this->me, ['distance_m', 'duration_seconds'], 'Run');
    }

    private function addSet(array $payload)
    {
        return $this->postJson("/api/workout-sessions/{$this->session->id}/sets", $payload);
    }

    public function test_set_with_reps_and_weight_is_saved(): void
    {
        $response = $this->addSet(['exercise_id' => $this->squat->id, 'reps' => 5, 'weight_kg' => 100.5])
            ->assertCreated()
            ->assertJsonPath('set.exercise_id', $this->squat->id)
            ->assertJsonPath('set.reps', 5)
            ->assertJsonPath('set.distance_m', null)
            ->assertJsonPath('set.duration_seconds', null);

        $this->assertEquals(100.5, $response->json('set.weight_kg'));
        $this->assertDatabaseHas('session_sets', ['workout_session_id' => $this->session->id, 'reps' => 5]);
    }

    public function test_set_of_a_global_exercise_is_accepted(): void
    {
        $this->addSet(['exercise_id' => $this->plank->id, 'duration_seconds' => 90])
            ->assertCreated()
            ->assertJsonPath('set.duration_seconds', 90);
    }

    public function test_set_of_a_cardio_exercise_takes_distance_and_time(): void
    {
        $this->addSet(['exercise_id' => $this->run->id, 'distance_m' => 5000, 'duration_seconds' => 1500])
            ->assertCreated()
            ->assertJsonPath('set.distance_m', 5000)
            ->assertJsonPath('set.duration_seconds', 1500);
    }

    public function test_every_metric_of_the_exercise_is_required(): void
    {
        $this->addSet(['exercise_id' => $this->squat->id, 'reps' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weight_kg');

        $this->addSet(['exercise_id' => $this->squat->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reps', 'weight_kg']);
    }

    public function test_metrics_the_exercise_does_not_measure_are_prohibited(): void
    {
        $this->addSet(['exercise_id' => $this->plank->id, 'duration_seconds' => 60, 'weight_kg' => 20])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weight_kg');

        $this->assertDatabaseCount('session_sets', 0);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidValues(): array
    {
        return [
            'zero reps'                 => [['reps' => 0, 'weight_kg' => 50], 'reps'],
            'negative reps'             => [['reps' => -3, 'weight_kg' => 50], 'reps'],
            'fractional reps'           => [['reps' => 2.5, 'weight_kg' => 50], 'reps'],
            'reps as text'              => [['reps' => 'five', 'weight_kg' => 50], 'reps'],
            'reps over the limit'       => [['reps' => 1000001, 'weight_kg' => 50], 'reps'],
            'negative weight'           => [['reps' => 5, 'weight_kg' => -1], 'weight_kg'],
            'weight with 3 decimals'    => [['reps' => 5, 'weight_kg' => 10.555], 'weight_kg'],
            'weight over the limit'     => [['reps' => 5, 'weight_kg' => 10000], 'weight_kg'],
            'weight as text'            => [['reps' => 5, 'weight_kg' => 'heavy'], 'weight_kg'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(array $values, string $field): void
    {
        $this->addSet(['exercise_id' => $this->squat->id, ...$values])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_weight_may_be_zero_for_assisted_or_bodyweight_work(): void
    {
        $this->addSet(['exercise_id' => $this->squat->id, 'reps' => 10, 'weight_kg' => 0])->assertCreated();
    }

    public function test_exercise_is_required_and_must_exist(): void
    {
        $this->addSet(['reps' => 5])->assertUnprocessable()->assertJsonValidationErrors('exercise_id');
        $this->addSet(['exercise_id' => 999999, 'reps' => 5])->assertUnprocessable()->assertJsonValidationErrors('exercise_id');
    }

    public function test_exercise_of_another_user_is_not_accepted(): void
    {
        $theirs = $this->makeExercise(User::factory()->create(), ['reps'], 'Theirs');

        $this->addSet(['exercise_id' => $theirs->id, 'reps' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exercise_id');
    }

    public function test_cannot_add_a_set_to_someone_elses_session(): void
    {
        $theirs = $this->makeSession(User::factory()->create());

        $this->postJson("/api/workout-sessions/{$theirs->id}/sets", ['exercise_id' => $this->plank->id, 'duration_seconds' => 30])
            ->assertForbidden();

        $this->assertDatabaseCount('session_sets', 0);
    }

    public function test_user_can_edit_a_set(): void
    {
        $set = $this->makeSet($this->session, $this->squat, ['reps' => 5, 'weight_kg' => 100]);

        $response = $this->putJson("/api/session-sets/{$set->id}", ['reps' => 6, 'weight_kg' => 102.5])
            ->assertOk()
            ->assertJsonPath('set.reps', 6);

        $this->assertEquals(102.5, $response->json('set.weight_kg'));
        $this->assertDatabaseHas('session_sets', ['id' => $set->id, 'reps' => 6]);
    }

    public function test_editing_a_set_follows_the_same_metric_rules(): void
    {
        $set = $this->makeSet($this->session, $this->plank, ['duration_seconds' => 60]);

        $this->putJson("/api/session-sets/{$set->id}", ['duration_seconds' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_seconds');

        $this->putJson("/api/session-sets/{$set->id}", ['duration_seconds' => 70, 'reps' => 3])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reps');
    }

    public function test_user_cannot_edit_or_delete_someone_elses_set(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeSet($this->makeSession($other), $this->plank, ['duration_seconds' => 60]);

        $this->putJson("/api/session-sets/{$theirs->id}", ['duration_seconds' => 1])->assertForbidden();
        $this->deleteJson("/api/session-sets/{$theirs->id}")->assertForbidden();

        $this->assertDatabaseHas('session_sets', ['id' => $theirs->id, 'duration_seconds' => 60]);
    }

    public function test_user_can_delete_a_set(): void
    {
        $set = $this->makeSet($this->session, $this->plank, ['duration_seconds' => 60]);

        $this->deleteJson("/api/session-sets/{$set->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Set deleted');

        $this->assertDatabaseMissing('session_sets', ['id' => $set->id]);
    }
}
