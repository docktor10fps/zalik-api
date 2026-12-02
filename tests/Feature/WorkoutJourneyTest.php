<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * End-to-end scenario through the public API only, with real tokens and no test helpers that touch the
 * database: two people register, one logs a whole workout from a template, the stats react, and the
 * other one can see them only after the friendship is accepted.
 */
class WorkoutJourneyTest extends TestCase
{
    use RefreshDatabase;

    // the sanctum guard remembers the first user it resolved, so it is reset when the "browser" changes
    private function actingWith(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function register(string $name, string $email): array
    {
        $response = $this->postJson('/api/auth/register', [
            'name'                  => $name,
            'email'                 => $email,
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        return [$response->json('token'), $response->json('user.id')];
    }

    public function test_a_user_logs_a_workout_and_shares_the_progress_with_a_friend(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'UTC'));

        [$annaToken, $annaId] = $this->register('Anna', 'anna@example.com');
        [$bobToken] = $this->register('Bob', 'bob@example.com');

        // Anna builds her own exercise and a template from it
        $exerciseId = $this->actingWith($annaToken)->postJson('/api/exercises', [
            'name'    => 'Bench press',
            'metrics' => ['reps', 'weight_kg'],
        ])->assertCreated()->json('exercise.id');

        $workoutId = $this->actingWith($annaToken)->postJson('/api/workouts', [
            'name'      => 'Chest day',
            'exercises' => [['exercise_id' => $exerciseId, 'planned_sets' => 3]],
        ])->assertCreated()->json('workout.id');

        // she starts the template and logs three sets
        $sessionId = $this->actingWith($annaToken)->postJson('/api/workout-sessions', ['workout_id' => $workoutId])
            ->assertCreated()
            ->json('workout_session.id');

        foreach ([[5, 60], [5, 62.5], [3, 65]] as [$reps, $weight]) {
            $setId = $this->actingWith($annaToken)->postJson("/api/workout-sessions/{$sessionId}/sets", [
                'exercise_id' => $exerciseId,
                'reps'        => $reps,
                'weight_kg'   => $weight,
            ])->assertCreated()->json('set.id');
        }

        // the last set was logged wrong: it was four reps
        $this->actingWith($annaToken)->putJson("/api/session-sets/{$setId}", ['reps' => 4, 'weight_kg' => 65])->assertOk();

        $this->travelTo(Carbon::parse('2026-12-02 13:00:00', 'UTC'));
        $this->actingWith($annaToken)->postJson("/api/workout-sessions/{$sessionId}/finish")->assertOk();

        // the finished workout is in the history, with its sets
        $this->actingWith($annaToken)->getJson("/api/workout-sessions/{$sessionId}")
            ->assertOk()
            ->assertJsonCount(3, 'workout_session.sets')
            ->assertJsonPath('workout_session.workout.name', 'Chest day');

        // and in the stats: 5*60 + 5*62.5 + 4*65 = 872.5 kg in one hour, best lift 65 kg x 4
        $stats = $this->actingWith($annaToken)->getJson('/api/stats')->assertOk();
        $this->assertSame(1, $stats->json('stats.totals.month.sessions'));
        $this->assertSame(3, $stats->json('stats.totals.month.sets'));
        $this->assertEquals(872.5, $stats->json('stats.totals.all_time.volume_kg'));
        $this->assertSame(3600, $stats->json('stats.totals.all_time.duration_seconds'));
        $this->assertSame(4, $stats->json('stats.records.0.set.reps'));
        $this->assertEquals(65, $stats->json('stats.records.0.set.weight_kg'));
        $this->assertSame('2026-12-02', $stats->json('stats.activity.days.0.date'));

        // Bob is a stranger for now
        $this->actingWith($bobToken)->getJson("/api/users/{$annaId}/stats")->assertForbidden();
        $this->actingWith($bobToken)->getJson("/api/workout-sessions/{$sessionId}")->assertForbidden();

        // Anna asks Bob, Bob sees an incoming request and accepts it
        $this->actingWith($annaToken)->postJson('/api/friendships', ['email' => 'bob@example.com'])->assertCreated();

        $request = $this->actingWith($bobToken)->getJson('/api/friendships')
            ->assertOk()
            ->assertJsonCount(1, 'friendships')
            ->assertJsonPath('friendships.0.incoming', true)
            ->assertJsonPath('friendships.0.user.name', 'Anna');

        $this->actingWith($bobToken)->getJson("/api/users/{$annaId}/stats")->assertForbidden();
        $this->actingWith($bobToken)->postJson('/api/friendships/' . $request->json('friendships.0.id') . '/accept')->assertOk();

        // now Bob sees her progress, but still not her private data
        $this->actingWith($bobToken)->getJson("/api/users/{$annaId}/stats")
            ->assertOk()
            ->assertJsonPath('stats.totals.all_time.sessions', 1)
            ->assertJsonCount(1, 'stats.records');
        $this->actingWith($bobToken)->getJson("/api/workout-sessions/{$sessionId}")->assertForbidden();

        // Bob's own numbers are untouched
        $this->actingWith($bobToken)->getJson('/api/stats')->assertJsonPath('stats.totals.all_time.sessions', 0);

        // unfriending closes the door again
        $friendshipId = $this->actingWith($annaToken)->getJson('/api/friendships')->json('friendships.0.id');
        $this->actingWith($annaToken)->deleteJson("/api/friendships/{$friendshipId}")->assertOk();
        $this->actingWith($bobToken)->getJson("/api/users/{$annaId}/stats")->assertForbidden();

        // logging out revokes only Anna's token
        $this->actingWith($annaToken)->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame(1, User::where('email', 'bob@example.com')->count());
    }
}
