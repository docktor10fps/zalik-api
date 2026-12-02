<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    // your own stats, and the stats of the people you are friends with
    public function viewStats(User $viewer, User $user): bool
    {
        return $viewer->is($user) || $viewer->isFriendWith($user);
    }
}
