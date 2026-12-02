<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// a friendship from the viewer's side: who is on the other end, and whether a request came to them or from them
class FriendshipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id'          => $this->id,
            'status'      => $this->status->value,
            'incoming'    => $this->addressee_id === $viewer->id,
            'user'        => FriendResource::make($this->otherThan($viewer)),
            'accepted_at' => $this->accepted_at,
            'created_at'  => $this->created_at,
        ];
    }
}
