<?php

namespace Tests\Feature;

use Tests\TestCase;

class Phase0GateFeatureTest extends TestCase
{
    public function test_api_health_endpoint_returns_ok_or_redirects_when_unauthenticated(): void
    {
        $response = $this->getJson('/api/v1/health');
        $this->assertTrue(in_array($response->getStatusCode(), [200, 302], true));
    }

    public function test_protected_crm_route_denies_unauthenticated_or_unauthorized_user(): void
    {
        $response = $this->get('/crm');
        $this->assertTrue(in_array($response->getStatusCode(), [302, 403], true));
    }
}
