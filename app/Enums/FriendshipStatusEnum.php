<?php

namespace App\Enums;

// a declined or cancelled request is deleted, so the pair can start over; "blocked" would be a new case here
enum FriendshipStatusEnum: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
}
