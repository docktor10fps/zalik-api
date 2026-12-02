<?php

namespace App\Http\Controllers;

use App\Services\Stats\StatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatsController extends Controller
{
    public function __construct(private readonly StatsService $statsService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['stats' => $this->statsService->forUser($request->user())]);
    }
}
