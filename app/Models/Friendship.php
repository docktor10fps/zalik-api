<?php

namespace App\Models;

use App\Enums\FriendshipStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['requester_id', 'addressee_id', 'status', 'accepted_at'])]
class Friendship extends Model
{
    protected function casts(): array
    {
        return [
            'status'      => FriendshipStatusEnum::class,
            'accepted_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function addressee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addressee_id');
    }

    // friendships the user sent or received
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('requester_id', $user->id)
            ->orWhere('addressee_id', $user->id));
    }

    // the friendship of these two people, whoever of them asked first
    public function scopeBetween(Builder $query, User $one, User $other): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('requester_id', $one->id)->where('addressee_id', $other->id))
            ->orWhere(fn (Builder $query) => $query->where('requester_id', $other->id)->where('addressee_id', $one->id)));
    }

    public function scopeAccepted(Builder $query): void
    {
        $query->where('status', FriendshipStatusEnum::Accepted);
    }

    public function involves(User $user): bool
    {
        return in_array($user->id, [$this->requester_id, $this->addressee_id], true);
    }

    // the person on the other side, as seen by $user
    public function otherThan(User $user): User
    {
        return $this->requester_id === $user->id ? $this->addressee : $this->requester;
    }
}
