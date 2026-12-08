<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;

abstract class TestCase extends BaseTestCase
{
    /**
     * Set up the test environment.
     *
     * After the in-memory sqlite DB is refreshed we (re)create Passport's
     * personal access client — `migrate:fresh` wipes it, and token issuance
     * (`User::createToken`) requires one.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Only relevant when a test refreshes the database (RefreshDatabase);
        // otherwise the OAuth tables do not exist yet.
        if (! Schema::hasTable('oauth_clients')) {
            return;
        }

        app(ClientRepository::class)->createPersonalAccessGrantClient(
            'Test Personal Access Client',
            config('auth.guards.api.provider')
        );
    }
}
