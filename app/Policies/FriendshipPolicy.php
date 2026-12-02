<?php

namespace App\Policies;

use App\Enums\FriendshipStatusEnum;
use App\Models\Friendship;
use App\Models\User;

class FriendshipPolicy
{
    // only the person the request was sent to can accept it, and only while it waits
    public function accept(User $user, Friendship $friendship): bool
    {
        return $friendship->status === FriendshipStatusEnum::Pending
            && $friendship->addressee_id === $user->id;
    }

    // either side can end it: decline a request, cancel your own, or unfriend
    public function delete(User $user, Friendship $friendship): bool
    {
        return $friendship->involves($user);
    }
}
