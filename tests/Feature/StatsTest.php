<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

/**
 * "Now" is frozen at 2026-12-02 12:00 UTC, which is 14:00 in Europe/Kyiv (UTC+2), the timezone stats are counted in.
 * Sessions are stored in UTC; a session at 22:30 UTC on 30 Nov is already 1 December for the user.
 * JSON writes 1212.0 as 1212, so sums that can have a decimal part are compared with assertEquals.
 */
class StatsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'UTC'));
    }

    private function utc(string $time): Carbon
    {
        return Carbon::parse($time, 'UTC');
    }

    public function test_guest_cannot_see_stats(): void
    {
        $this->getJson('/api/stats')->assertUnauthorized();
        $this->getJson('/api/users/1/stats')->assertUnauthorized();
    }

    public function test_user_without_workouts_gets_empty_stats(): void
    {
        $this->signIn();

        $response = $this->getJson('/api/stats')
            ->assertOk()
            ->assertJsonStructure(['stats' => [
                'activity' => ['from', 'today', 'days'],
                'totals'   => [
                    'month'    => ['sessions', 'sets', 'volume_kg', 'distance_m', 'duration_seconds'],
                    'all_time' => ['sessions', 'sets', 'volume_kg', 'distance_m', 'duration_seconds'],
                ],
                'records'  => [],
            ]])
            ->assertJsonCount(0, 'stats.activity.days')
            ->assertJsonCount(0, 'stats.records');

        foreach (['month', 'all_time'] as $period) {
            foreach (['sessions', 'sets', 'volume_kg', 'distance_m', 'duration_seconds'] as $total) {
                $this->assertEquals(0, $response->json("stats.totals.{$period}.{$total}"));
            }
        }
    }

    public function test_activity_window_covers_52_weeks_ending_today(): void
    {
        $this->signIn();

        $this->getJson('/api/stats')
            ->assertJsonPath('stats.activity.today', '2026-12-02')
            // Monday of this week (30 Nov) minus 51 weeks
            ->assertJsonPath('stats.activity.from', '2025-12-08');
    }

    public function test_totals_are_summed_per_period(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');
        $run = $this->makeExercise($me, ['distance_m', 'duration_seconds'], 'Run');
        $plank = $this->makeExercise($me, ['duration_seconds'], 'Plank');

        // this month, finished after one hour
        $first = $this->makeSession($me, $this->utc('2026-12-01 10:00:00'), $this->utc('2026-12-01 11:00:00'));
        $this->makeSet($first, $squat, ['reps' => 5, 'weight_kg' => 100]);     // 500
        $this->makeSet($first, $squat, ['reps' => 5, 'weight_kg' => 102.5]);   // 512.5
        $this->makeSet($first, $run, ['distance_m' => 5000, 'duration_seconds' => 1500]);

        // last month, finished after half an hour
        $old = $this->makeSession($me, $this->utc('2026-11-15 08:00:00'), $this->utc('2026-11-15 08:30:00'));
        $this->makeSet($old, $plank, ['duration_seconds' => 60]);
        $this->makeSet($old, $squat, ['reps' => 10, 'weight_kg' => 50]);      // 500

        // this month, still going: counts as a session and its sets, but has no length yet
        $active = $this->makeSession($me, $this->utc('2026-12-02 09:00:00'));
        $this->makeSet($active, $squat, ['reps' => 1, 'weight_kg' => 200]);   // 200

        $response = $this->getJson('/api/stats')->assertOk();

        $month = $response->json('stats.totals.month');
        $this->assertSame(2, $month['sessions']);
        $this->assertSame(4, $month['sets']);
        $this->assertEquals(1212.5, $month['volume_kg']);
        $this->assertSame(5000, $month['distance_m']);
        $this->assertSame(3600, $month['duration_seconds']);

        $all = $response->json('stats.totals.all_time');
        $this->assertSame(3, $all['sessions']);
        $this->assertSame(6, $all['sets']);
        $this->assertEquals(1712.5, $all['volume_kg']);
        $this->assertSame(5000, $all['distance_m']);
        $this->assertSame(5400, $all['duration_seconds']);
    }

    public function test_the_month_starts_at_midnight_in_the_users_timezone(): void
    {
        $me = $this->signIn();
        $this->makeSession($me, $this->utc('2026-11-30 21:30:00'));   // 23:30 on 30 Nov in Kyiv: still November
        $this->makeSession($me, $this->utc('2026-11-30 22:30:00'));   // 00:30 on 1 Dec in Kyiv: December

        $this->getJson('/api/stats')
            ->assertJsonPath('stats.totals.month.sessions', 1)
            ->assertJsonPath('stats.totals.all_time.sessions', 2);
    }

    public function test_activity_groups_sessions_by_the_users_calendar_day(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me);

        $beforeMidnight = $this->makeSession($me, $this->utc('2026-11-30 21:30:00'));   // 30 Nov in Kyiv
        $this->makeSession($me, $this->utc('2026-11-30 22:30:00'));                      // 1 Dec in Kyiv
        $morning = $this->makeSession($me, $this->utc('2026-12-01 10:00:00'));
        $evening = $this->makeSession($me, $this->utc('2026-12-01 18:00:00'));
        $this->makeSession($me, $this->utc('2025-12-07 12:00:00'));                      // before the window

        $this->makeSet($beforeMidnight, $squat, ['reps' => 5, 'weight_kg' => 50]);
        $this->makeSet($morning, $squat, ['reps' => 5, 'weight_kg' => 60]);
        $this->makeSet($morning, $squat, ['reps' => 5, 'weight_kg' => 70]);
        $this->makeSet($evening, $squat, ['reps' => 5, 'weight_kg' => 80]);

        $this->getJson('/api/stats')
            ->assertOk()
            ->assertJsonCount(2, 'stats.activity.days')
            ->assertJsonPath('stats.activity.days.0.date', '2026-11-30')
            ->assertJsonPath('stats.activity.days.0.sessions', 1)
            ->assertJsonPath('stats.activity.days.0.sets', 1)
            ->assertJsonPath('stats.activity.days.1.date', '2026-12-01')
            ->assertJsonPath('stats.activity.days.1.sessions', 3)
            ->assertJsonPath('stats.activity.days.1.sets', 3);

    }

    public function test_stats_do_not_include_other_users_workouts(): void
    {
        $this->signIn();
        $other = User::factory()->create();
        $theirSquat = $this->makeExercise($other, ['reps', 'weight_kg'], 'Squat');
        $this->makeSet($this->makeSession($other, $this->utc('2026-12-01 10:00:00')), $theirSquat, ['reps' => 5, 'weight_kg' => 100]);

        $this->getJson('/api/stats')
            ->assertJsonPath('stats.totals.all_time.sessions', 0)
            ->assertJsonPath('stats.totals.all_time.sets', 0)
            ->assertJsonCount(0, 'stats.records')
            ->assertJsonCount(0, 'stats.activity.days');

    }

    public function test_records_hold_the_best_set_of_each_exercise_by_its_main_metric(): void
    {
        $me = $this->signIn();
        $squat = $this->makeExercise($me, ['reps', 'weight_kg'], 'Squat');        // heaviest weight
        $run = $this->makeExercise($me, ['distance_m', 'duration_seconds'], 'Run'); // longest distance
        $plank = $this->makeExercise($me, ['duration_seconds'], 'Plank');          // longest hold
        $pushUp = $this->makeExercise($me, ['reps'], 'Push-up');                   // most reps

        $oldest = $this->makeSession($me, $this->utc('2026-10-01 10:00:00'));
        $middle = $this->makeSession($me, $this->utc('2026-11-01 10:00:00'));
        $newest = $this->makeSession($me, $this->utc('2026-12-01 10:00:00'));

        $this->makeSet($oldest, $squat, ['reps' => 5, 'weight_kg' => 100]);
        $this->makeSet($oldest, $pushUp, ['reps' => 20]);

        $this->makeSet($middle, $squat, ['reps' => 3, 'weight_kg' => 120]);     // first time at 120
        $this->makeSet($middle, $run, ['distance_m' => 5000, 'duration_seconds' => 1500]);
        $this->makeSet($middle, $run, ['distance_m' => 10000, 'duration_seconds' => 3600]);

        $this->makeSet($newest, $squat, ['reps' => 8, 'weight_kg' => 120]);     // a tie: the earlier set keeps the record
        $this->makeSet($newest, $plank, ['duration_seconds' => 90]);
        $this->makeSet($newest, $pushUp, ['reps' => 25]);

        $response = $this->getJson('/api/stats')->assertOk()->assertJsonCount(4, 'stats.records');

        $records = collect($response->json('stats.records'))->keyBy('set.exercise_id');

        $this->assertSame('weight_kg', $records[$squat->id]['metric']);
        $this->assertSame($middle->id, $records[$squat->id]['workout_session_id']);
        $this->assertSame(3, $records[$squat->id]['set']['reps']);
        $this->assertEquals(120, $records[$squat->id]['set']['weight_kg']);

        $this->assertSame('distance_m', $records[$run->id]['metric']);
        $this->assertSame($middle->id, $records[$run->id]['workout_session_id']);
        $this->assertSame(10000, $records[$run->id]['set']['distance_m']);

        $this->assertSame('duration_seconds', $records[$plank->id]['metric']);
        $this->assertSame($newest->id, $records[$plank->id]['workout_session_id']);
        $this->assertSame(90, $records[$plank->id]['set']['duration_seconds']);

        $this->assertSame('reps', $records[$pushUp->id]['metric']);
        $this->assertSame($newest->id, $records[$pushUp->id]['workout_session_id']);
        $this->assertSame(25, $records[$pushUp->id]['set']['reps']);

        // the freshest records come first
        $freshest = collect($response->json('stats.records'))->take(2)->pluck('set.exercise_id')->all();
        $this->assertEqualsCanonicalizing([$plank->id, $pushUp->id], $freshest);
    }

    public function test_user_can_see_own_stats_through_the_user_endpoint(): void
    {
        $me = $this->signIn();
        $this->makeSession($me, $this->utc('2026-12-01 10:00:00'));

        $this->getJson("/api/users/{$me->id}/stats")
            ->assertOk()
            ->assertJsonPath('stats.totals.all_time.sessions', 1);
    }

    public function test_friend_can_see_a_friends_stats(): void
    {
        $me = $this->signIn();
        $friend = User::factory()->create();
        $this->befriend($me, $friend);

        $squat = $this->makeExercise($friend, ['reps', 'weight_kg'], 'Squat');
        $this->makeSet($this->makeSession($friend, $this->utc('2026-12-01 10:00:00')), $squat, ['reps' => 5, 'weight_kg' => 100]);

        $this->getJson("/api/users/{$friend->id}/stats")
            ->assertOk()
            ->assertJsonPath('stats.totals.all_time.sessions', 1)
            ->assertJsonPath('stats.totals.all_time.sets', 1)
            ->assertJsonCount(1, 'stats.records');
    }

    public function test_friendship_works_in_both_directions(): void
    {
        $me = $this->signIn();
        $friend = User::factory()->create();
        $this->befriend($friend, $me);   // the friend asked first

        $this->getJson("/api/users/{$friend->id}/stats")->assertOk();
    }

    public function test_stranger_cannot_see_stats(): void
    {
        $this->signIn();
        $stranger = User::factory()->create();

        $this->getJson("/api/users/{$stranger->id}/stats")->assertForbidden();
    }

    public function test_pending_request_does_not_open_stats(): void
    {
        $me = $this->signIn();
        $someone = User::factory()->create();
        $this->makePendingRequest($me, $someone);

        $this->getJson("/api/users/{$someone->id}/stats")->assertForbidden();
    }

    public function test_unfriended_user_loses_access(): void
    {
        $me = $this->signIn();
        $friend = User::factory()->create();
        $friendship = $this->befriend($me, $friend);
        $this->getJson("/api/users/{$friend->id}/stats")->assertOk();

        $friendship->delete();

        $this->getJson("/api/users/{$friend->id}/stats")->assertForbidden();
    }

    public function test_admin_can_see_anyones_stats(): void
    {
        $this->signIn($this->makeAdmin());
        $someone = User::factory()->create();

        $this->getJson("/api/users/{$someone->id}/stats")->assertOk();
    }

    public function test_unknown_user_returns_404(): void
    {
        $this->signIn();

        $this->getJson('/api/users/999999/stats')->assertNotFound();
    }
}
