<?php

namespace Tests\Unit;

use App\Enums\FriendshipStatusEnum;
use App\Models\Exercise;
use App\Models\Friendship;
use App\Models\SessionSet;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Policies are checked through the Gate, the way controllers do it, so the admin shortcut
 * (Gate::before in AppServiceProvider) is part of what is tested. No database is needed.
 */
class PoliciesTest extends TestCase
{
    private function user(int $id, string $role = 'user'): User
    {
        return User::factory()->make(['id' => $id, 'role' => $role]);
    }

    private function allows(User $user, string $ability, object $model): bool
    {
        return Gate::forUser($user)->allows($ability, $model);
    }

    public function test_exercise_can_be_changed_only_by_its_owner(): void
    {
        $exercise = (new Exercise)->forceFill(['user_id' => 1]);

        foreach (['update', 'delete'] as $ability) {
            $this->assertTrue($this->allows($this->user(1), $ability, $exercise));
            $this->assertFalse($this->allows($this->user(2), $ability, $exercise));
        }
    }

    public function test_global_exercise_belongs_to_nobody(): void
    {
        $global = (new Exercise)->forceFill(['user_id' => null]);

        $this->assertFalse($this->allows($this->user(1), 'update', $global));
        $this->assertFalse($this->allows($this->user(1), 'delete', $global));
    }

    public function test_admin_can_change_any_exercise_including_global_ones(): void
    {
        $admin = $this->user(99, 'admin');

        $this->assertTrue($this->allows($admin, 'update', (new Exercise)->forceFill(['user_id' => 1])));
        $this->assertTrue($this->allows($admin, 'delete', (new Exercise)->forceFill(['user_id' => null])));
    }

    public function test_workout_belongs_to_its_owner(): void
    {
        $workout = (new Workout)->forceFill(['user_id' => 1]);

        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue($this->allows($this->user(1), $ability, $workout), "owner: {$ability}");
            $this->assertFalse($this->allows($this->user(2), $ability, $workout), "stranger: {$ability}");
        }
    }

    public function test_workout_session_belongs_to_its_owner(): void
    {
        $session = (new WorkoutSession)->forceFill(['user_id' => 1]);

        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue($this->allows($this->user(1), $ability, $session), "owner: {$ability}");
            $this->assertFalse($this->allows($this->user(2), $ability, $session), "stranger: {$ability}");
        }
    }

    public function test_set_follows_the_owner_of_its_session(): void
    {
        $set = (new SessionSet)->setRelation('workoutSession', (new WorkoutSession)->forceFill(['user_id' => 1]));

        foreach (['update', 'delete'] as $ability) {
            $this->assertTrue($this->allows($this->user(1), $ability, $set), "owner: {$ability}");
            $this->assertFalse($this->allows($this->user(2), $ability, $set), "stranger: {$ability}");
        }
    }

    public function test_admin_can_do_anything_with_workouts_sessions_and_sets(): void
    {
        $admin = $this->user(99, 'admin');
        $session = (new WorkoutSession)->forceFill(['user_id' => 1]);

        $this->assertTrue($this->allows($admin, 'view', (new Workout)->forceFill(['user_id' => 1])));
        $this->assertTrue($this->allows($admin, 'update', $session));
        $this->assertTrue($this->allows($admin, 'delete', (new SessionSet)->setRelation('workoutSession', $session)));
    }

    private function friendship(FriendshipStatusEnum $status, int $from = 1, int $to = 2): Friendship
    {
        return (new Friendship)->forceFill(['requester_id' => $from, 'addressee_id' => $to, 'status' => $status]);
    }

    public function test_only_the_addressee_can_accept_and_only_a_pending_request(): void
    {
        $pending = $this->friendship(FriendshipStatusEnum::Pending);

        $this->assertTrue($this->allows($this->user(2), 'accept', $pending));
        $this->assertFalse($this->allows($this->user(1), 'accept', $pending), 'the requester cannot accept their own request');
        $this->assertFalse($this->allows($this->user(3), 'accept', $pending), 'a third party cannot accept');
        $this->assertFalse($this->allows($this->user(2), 'accept', $this->friendship(FriendshipStatusEnum::Accepted)), 'already accepted');
    }

    public function test_either_side_can_delete_a_friendship_but_nobody_else(): void
    {
        foreach ([FriendshipStatusEnum::Pending, FriendshipStatusEnum::Accepted] as $status) {
            $friendship = $this->friendship($status);

            $this->assertTrue($this->allows($this->user(1), 'delete', $friendship));
            $this->assertTrue($this->allows($this->user(2), 'delete', $friendship));
            $this->assertFalse($this->allows($this->user(3), 'delete', $friendship));
        }
    }

    public function test_viewing_own_stats_is_always_allowed(): void
    {
        $me = $this->user(1);

        $this->assertTrue(Gate::forUser($me)->allows('viewStats', $me));
    }
}
