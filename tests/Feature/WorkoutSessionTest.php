<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class WorkoutSessionTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    public function test_guest_cannot_use_workout_sessions(): void
    {
        $this->getJson('/api/workout-sessions')->assertUnauthorized();
        $this->postJson('/api/workout-sessions')->assertUnauthorized();
        $this->postJson('/api/workout-sessions/1/sets', [])->assertUnauthorized();
        $this->putJson('/api/session-sets/1', [])->assertUnauthorized();
        $this->deleteJson('/api/session-sets/1')->assertUnauthorized();
    }

    public function test_user_can_start_a_free_workout(): void
    {
        $me = $this->signIn();
        $this->travelTo(Carbon::parse('2026-12-02 10:00:00', 'UTC'));

        $this->postJson('/api/workout-sessions', ['notes' => 'Morning run'])
            ->assertCreated()
            ->assertJsonPath('workout_session.workout_id', null)
            ->assertJsonPath('workout_session.notes', 'Morning run')
            ->assertJsonPath('workout_session.finished_at', null)
            ->assertJsonStructure(['workout_session' => ['id', 'started_at']]);

        $session = $me->workoutSessions()->firstOrFail();
        $this->assertTrue($session->started_at->equalTo(Carbon::parse('2026-12-02 10:00:00', 'UTC')));
    }

    public function test_user_can_start_a_workout_from_own_template(): void
    {
        $me = $this->signIn();
        $workout = $this->makeWorkout($me, 'Leg day', [[$this->makeExercise($me), 3]]);

        $this->postJson('/api/workout-sessions', ['workout_id' => $workout->id])
            ->assertCreated()
            ->assertJsonPath('workout_session.workout_id', $workout->id);
    }

    public function test_user_cannot_start_a_workout_from_someone_elses_template(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeWorkout($other, 'Private', [[$this->makeExercise($other, ['reps'], 'Theirs'), 3]]);
        $this->signIn();

        $this->postJson('/api/workout-sessions', ['workout_id' => $theirs->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('workout_id');
    }

    public function test_notes_are_limited_to_5000_characters(): void
    {
        $this->signIn();

        $this->postJson('/api/workout-sessions', ['notes' => str_repeat('a', 5001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');
    }

    public function test_index_is_paginated_newest_first_and_only_own(): void
    {
        $me = $this->signIn();
        $other = User::factory()->create();
        $old = $this->makeSession($me, Carbon::parse('2026-11-01 10:00:00', 'UTC'));
        $new = $this->makeSession($me, Carbon::parse('2026-12-01 10:00:00', 'UTC'));
        $this->makeSession($other, Carbon::parse('2026-12-02 10:00:00', 'UTC'));
        $this->makeSet($new, $this->makeExercise($me), ['reps' => 5, 'weight_kg' => 100]);

        $this->getJson('/api/workout-sessions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.0.sets_count', 1)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.1.sets_count', 0);
    }

    public function test_user_can_view_a_session_with_its_sets_and_exercises(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');
        $session = $this->makeSession($me);
        $this->makeSet($session, $squat, ['reps' => 5, 'weight_kg' => 100]);
        $this->makeSet($session, $squat, ['reps' => 3, 'weight_kg' => 110]);

        $response = $this->getJson("/api/workout-sessions/{$session->id}")
            ->assertOk()
            ->assertJsonCount(2, 'workout_session.sets')
            ->assertJsonPath('workout_session.sets.0.reps', 5)
            ->assertJsonPath('workout_session.sets.0.exercise.name', 'Squat');

        // JSON writes 110.0 as 110, so numbers with a decimal part are compared loosely
        $this->assertEquals(110, $response->json('workout_session.sets.1.weight_kg'));
    }

    public function test_user_cannot_touch_someone_elses_session(): void
    {
        $other = User::factory()->create();
        $theirs = $this->makeSession($other);
        $this->signIn();

        $this->getJson("/api/workout-sessions/{$theirs->id}")->assertForbidden();
        $this->putJson("/api/workout-sessions/{$theirs->id}", ['notes' => 'mine now'])->assertForbidden();
        $this->postJson("/api/workout-sessions/{$theirs->id}/finish")->assertForbidden();
        $this->deleteJson("/api/workout-sessions/{$theirs->id}")->assertForbidden();

        $this->assertDatabaseHas('workout_sessions', ['id' => $theirs->id, 'finished_at' => null, 'notes' => null]);
    }

    public function test_user_can_edit_notes(): void
    {
        $me = $this->signIn();
        $session = $this->makeSession($me);

        $this->putJson("/api/workout-sessions/{$session->id}", ['notes' => 'Felt strong'])
            ->assertOk()
            ->assertJsonPath('workout_session.notes', 'Felt strong');

        $this->assertDatabaseHas('workout_sessions', ['id' => $session->id, 'notes' => 'Felt strong']);
    }

    public function test_finishing_stamps_the_end_time_once(): void
    {
        $me = $this->signIn();
        $this->travelTo(Carbon::parse('2026-12-02 10:00:00', 'UTC'));
        $session = $this->makeSession($me);

        $this->travelTo(Carbon::parse('2026-12-02 11:00:00', 'UTC'));
        $this->postJson("/api/workout-sessions/{$session->id}/finish")->assertOk();
        $this->assertTrue($session->fresh()->finished_at->equalTo(Carbon::parse('2026-12-02 11:00:00', 'UTC')));

        // pressing "finish" again must not move the end time
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'UTC'));
        $this->postJson("/api/workout-sessions/{$session->id}/finish")->assertOk();
        $this->assertTrue($session->fresh()->finished_at->equalTo(Carbon::parse('2026-12-02 11:00:00', 'UTC')));
    }

    public function test_deleting_a_session_removes_its_sets(): void
    {
        $me = $this->signIn();
        $session = $this->makeSession($me);
        $this->makeSet($session, $this->makeExercise($me), ['reps' => 5, 'weight_kg' => 100]);

        $this->deleteJson("/api/workout-sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Workout session deleted');

        $this->assertDatabaseMissing('workout_sessions', ['id' => $session->id]);
        $this->assertDatabaseCount('session_sets', 0);
    }
}
