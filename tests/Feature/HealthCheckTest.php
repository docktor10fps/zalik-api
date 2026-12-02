<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_unknown_api_route_returns_json_404(): void
    {
        $this->getJson('/api/does-not-exist')->assertNotFound();
    }

    public function test_protected_api_routes_reject_guests_with_json_401(): void
    {
        foreach (['/api/exercises', '/api/workouts', '/api/workout-sessions', '/api/stats', '/api/friendships', '/api/auth/me'] as $uri) {
            $this->getJson($uri)->assertUnauthorized()->assertJsonStructure(['message']);
        }
    }
}
