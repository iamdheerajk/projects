<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ApiHealthTest extends TestCase
{
    public function test_versioned_health_endpoint_reports_api_liveness(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'ok']]);
    }

    public function test_unknown_api_route_uses_the_json_error_envelope(): void
    {
        $this->get('/api/v1/unknown')
            ->assertNotFound()
            ->assertExactJson(['error' => ['status' => 404, 'message' => 'Not Found']]);
    }

    public function test_method_errors_keep_the_allow_header(): void
    {
        $this->postJson('/api/v1/health')
            ->assertMethodNotAllowed()
            ->assertHeader('Allow', 'GET, HEAD')
            ->assertJsonPath('error.status', 405);
    }

    public function test_health_allows_only_configured_frontend_origins(): void
    {
        config(['cors.allowed_origins' => ['https://academy.example.com', 'http://localhost:3000']]);

        $this->getJson('/api/v1/health', ['Origin' => 'https://academy.example.com'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://academy.example.com');

        $this->getJson('/api/v1/health', ['Origin' => 'https://unlisted.example.com'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
