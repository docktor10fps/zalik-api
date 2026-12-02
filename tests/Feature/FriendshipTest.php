<?php

namespace Tests\Feature;

use App\Enums\FriendshipStatusEnum;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class FriendshipTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    public function test_guest_cannot_use_friendships(): void
    {
        $this->getJson('/api/friendships')->assertUnauthorized();
        $this->postJson('/api/friendships', ['email' => 'a@b.c'])->assertUnauthorized();
        $this->postJson('/api/friendships/1/accept')->assertUnauthorized();
        $this->deleteJson('/api/friendships/1')->assertUnauthorized();
    }

    public function test_user_can_send_a_request_by_email(): void
    {
        $me = $this->signIn();
        $anna = User::factory()->create(['name' => 'Anna', 'email' => 'anna@example.com']);

        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])
            ->assertCreated()
            ->assertJsonPath('friendship.status', 'pending')
            ->assertJsonPath('friendship.incoming', false)
            ->assertJsonPath('friendship.user.id', $anna->id)
            ->assertJsonPath('friendship.user.name', 'Anna')
            ->assertJsonMissingPath('friendship.user.role');

        $this->assertDatabaseHas('friendships', [
            'requester_id' => $me->id,
            'addressee_id' => $anna->id,
            'status'       => 'pending',
        ]);
    }

    public function test_request_needs_an_email_of_an_existing_user(): void
    {
        $this->signIn();

        $this->postJson('/api/friendships', [])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/friendships', ['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/friendships', ['email' => 'nobody@example.com'])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_user_cannot_befriend_themselves(): void
    {
        $me = $this->signIn(User::factory()->create(['email' => 'me@example.com']));

        $this->postJson('/api/friendships', ['email' => 'me@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        // the same address in another letter case is still the same person
        $this->postJson('/api/friendships', ['email' => 'ME@Example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_the_same_request_cannot_be_sent_twice(): void
    {
        $this->signIn();
        User::factory()->create(['email' => 'anna@example.com']);

        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])->assertCreated();
        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])->assertStatus(409);

        $this->assertDatabaseCount('friendships', 1);
    }

    public function test_asking_someone_who_already_asked_you_accepts_their_request(): void
    {
        $anna = User::factory()->create(['email' => 'anna@example.com']);
        $me = $this->signIn();
        $this->makePendingRequest($anna, $me);

        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])
            ->assertOk()
            ->assertJsonPath('friendship.status', 'accepted');

        $this->assertDatabaseCount('friendships', 1);
        $this->assertTrue($me->isFriendWith($anna));
        $this->assertNotNull(Friendship::firstOrFail()->accepted_at);
    }

    public function test_friends_cannot_be_requested_again(): void
    {
        $anna = User::factory()->create(['email' => 'anna@example.com']);
        $me = $this->signIn();
        $this->befriend($anna, $me);

        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])->assertStatus(409);
    }

    public function test_index_shows_requests_in_both_directions_and_only_mine(): void
    {
        $me = $this->signIn();
        $anna = User::factory()->create(['name' => 'Anna']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $carl = User::factory()->create();
        $dina = User::factory()->create();
        $this->makePendingRequest($me, $anna);      // outgoing
        $this->makePendingRequest($bob, $me);       // incoming
        $this->befriend($carl, $me);                // accepted
        $this->makePendingRequest($carl, $dina);    // unrelated to me

        $response = $this->getJson('/api/friendships')
            ->assertOk()
            ->assertJsonCount(3, 'friendships');

        $byName = collect($response->json('friendships'))->keyBy('user.name');
        $this->assertFalse($byName['Anna']['incoming']);
        $this->assertSame('pending', $byName['Anna']['status']);
        $this->assertTrue($byName['Bob']['incoming']);
        $this->assertSame('pending', $byName['Bob']['status']);
        $this->assertSame('accepted', $byName[$carl->name]['status']);
    }

    public function test_addressee_can_accept_a_request(): void
    {
        $anna = User::factory()->create();
        $me = $this->signIn();
        $request = $this->makePendingRequest($anna, $me);

        $this->postJson("/api/friendships/{$request->id}/accept")
            ->assertOk()
            ->assertJsonPath('friendship.status', 'accepted')
            ->assertJsonPath('friendship.incoming', true)
            ->assertJsonPath('friendship.user.id', $anna->id);

        $fresh = $request->fresh();
        $this->assertSame(FriendshipStatusEnum::Accepted, $fresh->status);
        $this->assertNotNull($fresh->accepted_at);
    }

    public function test_requester_cannot_accept_their_own_request(): void
    {
        $me = $this->signIn();
        $request = $this->makePendingRequest($me, User::factory()->create());

        $this->postJson("/api/friendships/{$request->id}/accept")->assertForbidden();

        $this->assertSame(FriendshipStatusEnum::Pending, $request->fresh()->status);
    }

    public function test_third_party_cannot_accept_a_request(): void
    {
        $request = $this->makePendingRequest(User::factory()->create(), User::factory()->create());
        $this->signIn();

        $this->postJson("/api/friendships/{$request->id}/accept")->assertForbidden();
    }

    public function test_an_accepted_request_cannot_be_accepted_again(): void
    {
        $anna = User::factory()->create();
        $me = $this->signIn();
        $friendship = $this->befriend($anna, $me);

        $this->postJson("/api/friendships/{$friendship->id}/accept")->assertForbidden();
    }

    public function test_addressee_can_decline_a_request(): void
    {
        $anna = User::factory()->create();
        $me = $this->signIn();
        $request = $this->makePendingRequest($anna, $me);

        $this->deleteJson("/api/friendships/{$request->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Friendship deleted');

        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_requester_can_cancel_their_request(): void
    {
        $me = $this->signIn();
        $request = $this->makePendingRequest($me, User::factory()->create());

        $this->deleteJson("/api/friendships/{$request->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_either_friend_can_unfriend(): void
    {
        $anna = User::factory()->create();
        $me = $this->signIn();
        $friendship = $this->befriend($me, $anna);

        $this->deleteJson("/api/friendships/{$friendship->id}")->assertOk();

        $this->assertFalse($me->isFriendWith($anna));
    }

    public function test_third_party_cannot_delete_a_friendship(): void
    {
        $friendship = $this->befriend(User::factory()->create(), User::factory()->create());
        $this->signIn();

        $this->deleteJson("/api/friendships/{$friendship->id}")->assertForbidden();

        $this->assertDatabaseCount('friendships', 1);
    }

    public function test_after_unfriending_the_pair_can_start_over(): void
    {
        $this->signIn();
        User::factory()->create(['email' => 'anna@example.com']);

        $id = $this->postJson('/api/friendships', ['email' => 'anna@example.com'])->assertCreated()->json('friendship.id');
        $this->deleteJson("/api/friendships/{$id}")->assertOk();

        $this->postJson('/api/friendships', ['email' => 'anna@example.com'])->assertCreated();
        $this->assertDatabaseCount('friendships', 1);
    }

    public function test_missing_friendship_returns_404(): void
    {
        $this->signIn();

        $this->postJson('/api/friendships/999999/accept')->assertNotFound();
        $this->deleteJson('/api/friendships/999999')->assertNotFound();
    }
}
