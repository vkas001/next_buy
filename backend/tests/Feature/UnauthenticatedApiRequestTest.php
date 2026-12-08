<?php

namespace Tests\Feature;

use Tests\TestCase;

class UnauthenticatedApiRequestTest extends TestCase
{
    public function test_unauthenticated_api_request_returns_401_json_not_500(): void
    {
        // Without an Accept header — the exact case that previously crashed
        // with RouteNotFoundException ("Route [login] not defined") because
        // the default guest redirect targeted a web login route that does
        // not exist in this API-only application.
        $this->postJson('/api/central/tenants/test/users', ['name' => 'x'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->get('/api/central/tenants')
            ->assertStatus(401)
            ->assertHeader('content-type', 'application/json');
    }
}
