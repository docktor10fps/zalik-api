<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Stats\StatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StatsController extends Controller
{
    public function __construct(private readonly StatsService $statsService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['stats' => $this->statsService->forUser($request->user())]);
    }

    // the same numbers on a friend's profile; UserPolicy lets only friends see them
    public function showForUser(User $user): JsonResponse
    {
        Gate::authorize('viewStats', $user);

        return response()->json(['stats' => $this->statsService->forUser($user)]);
    }
}
