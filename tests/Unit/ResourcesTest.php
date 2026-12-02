<?php

namespace Tests\Unit;

use App\Http\Resources\FriendResource;
use App\Http\Resources\FriendshipResource;
use App\Http\Resources\UserResource;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class ResourcesTest extends TestCase
{
    public function test_user_resource_exposes_only_public_account_fields(): void
    {
        $user = User::factory()->make(['id' => 5, 'name' => 'Anna', 'email' => 'anna@example.com', 'role' => 'admin']);

        $data = UserResource::make($user)->resolve();

        $this->assertSame(['id', 'name', 'email', 'role'], array_keys($data));
        $this->assertSame(5, $data['id']);
        $this->assertSame('admin', $data['role']);
    }

    public function test_friend_resource_hides_the_role(): void
    {
        $user = User::factory()->make(['id' => 5, 'name' => 'Anna', 'email' => 'anna@example.com', 'role' => 'admin']);

        $data = FriendResource::make($user)->resolve();

        $this->assertSame(['id', 'name', 'email'], array_keys($data));
    }

    private function viewedBy(User $viewer, Friendship $friendship): array
    {
        $request = Request::create('/api/friendships');
        $request->setUserResolver(fn () => $viewer);

        return FriendshipResource::make($friendship)->response($request)->getData(true)['data'];
    }

    public function test_friendship_is_shown_from_the_viewers_side(): void
    {
        $anna = User::factory()->make(['id' => 1, 'name' => 'Anna']);
        $bob = User::factory()->make(['id' => 2, 'name' => 'Bob']);
        $friendship = (new Friendship)->forceFill(['id' => 7, 'requester_id' => 1, 'addressee_id' => 2, 'status' => 'pending']);
        $friendship->setRelation('requester', $anna)->setRelation('addressee', $bob);

        $forAnna = $this->viewedBy($anna, $friendship);
        $this->assertSame(7, $forAnna['id']);
        $this->assertSame('pending', $forAnna['status']);
        $this->assertFalse($forAnna['incoming']);
        $this->assertSame('Bob', $forAnna['user']['name']);

        $forBob = $this->viewedBy($bob, $friendship);
        $this->assertTrue($forBob['incoming']);
        $this->assertSame('Anna', $forBob['user']['name']);
        $this->assertArrayNotHasKey('role', $forBob['user']);
    }
}
