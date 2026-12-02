<?php

namespace App\Services;

use App\Enums\FriendshipStatusEnum;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class FriendshipService
{
    // friends and requests both ways in one list; the client groups them by status and direction
    public function list(User $user): Collection
    {
        return Friendship::involving($user)
            ->with(['requester', 'addressee'])
            ->latest()
            ->get();
    }

    public function request(User $requester, string $email): Friendship
    {
        $addressee = User::where('email', $email)->firstOrFail();
        $existing = Friendship::between($requester, $addressee)->first();

        // they already asked you, so asking them back is simply saying yes
        if ($existing?->status === FriendshipStatusEnum::Pending && $existing->addressee_id === $requester->id) {
            return $this->accept($existing);
        }

        if ($existing) {
            abort(409, 'Already friends or the request is already sent');
        }

        return Friendship::create([
            'requester_id' => $requester->id,
            'addressee_id' => $addressee->id,
            'status'       => FriendshipStatusEnum::Pending,
        ]);
    }

    public function accept(Friendship $friendship): Friendship
    {
        $friendship->update([
            'status'      => FriendshipStatusEnum::Accepted,
            'accepted_at' => now(),
        ]);

        return $friendship;
    }

    // declining, cancelling and unfriending end the same way: the row goes, and the pair can start over
    public function delete(Friendship $friendship): void
    {
        $friendship->delete();
    }
}
