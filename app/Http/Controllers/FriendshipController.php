<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFriendshipRequest;
use App\Http\Resources\FriendshipResource;
use App\Models\Friendship;
use App\Services\FriendshipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FriendshipController extends Controller
{
    public function __construct(private readonly FriendshipService $friendshipService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'friendships' => FriendshipResource::collection($this->friendshipService->list($request->user())),
        ]);
    }

    public function store(StoreFriendshipRequest $request): JsonResponse
    {
        $friendship = $this->friendshipService->request($request->user(), $request->validated('email'));

        // a new request is 201; asking someone who already asked you accepts theirs, which creates nothing
        return response()->json(
            ['friendship' => FriendshipResource::make($friendship)],
            $friendship->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function accept(Friendship $friendship): JsonResponse
    {
        Gate::authorize('accept', $friendship);

        $friendship = $this->friendshipService->accept($friendship);

        return response()->json(['friendship' => FriendshipResource::make($friendship)]);
    }

    public function destroy(Friendship $friendship): JsonResponse
    {
        Gate::authorize('delete', $friendship);

        $this->friendshipService->delete($friendship);

        return response()->json(['message' => 'Friendship deleted']);
    }
}
