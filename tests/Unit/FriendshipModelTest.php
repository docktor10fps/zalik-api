<?php

namespace Tests\Unit;

use App\Enums\FriendshipStatusEnum;
use App\Models\Friendship;
use App\Models\User;
use Tests\TestCase;

class FriendshipModelTest extends TestCase
{
    private function pair(): array
    {
        $anna = User::factory()->make(['id' => 1, 'name' => 'Anna']);
        $bob = User::factory()->make(['id' => 2, 'name' => 'Bob']);
        $friendship = (new Friendship)->forceFill(['requester_id' => 1, 'addressee_id' => 2, 'status' => 'pending']);
        $friendship->setRelation('requester', $anna)->setRelation('addressee', $bob);

        return [$friendship, $anna, $bob];
    }

    public function test_status_is_cast_to_an_enum(): void
    {
        [$friendship] = $this->pair();

        $this->assertSame(FriendshipStatusEnum::Pending, $friendship->status);
    }

    public function test_involves_both_sides_but_not_a_stranger(): void
    {
        [$friendship, $anna, $bob] = $this->pair();
        $stranger = User::factory()->make(['id' => 3]);

        $this->assertTrue($friendship->involves($anna));
        $this->assertTrue($friendship->involves($bob));
        $this->assertFalse($friendship->involves($stranger));
    }

    public function test_other_than_returns_the_person_on_the_other_side(): void
    {
        [$friendship, $anna, $bob] = $this->pair();

        $this->assertSame($bob, $friendship->otherThan($anna));
        $this->assertSame($anna, $friendship->otherThan($bob));
    }
}
