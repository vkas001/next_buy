<?php

namespace Tests\Feature;

use App\Services\Ird\IrdPanService;
use Tests\TenantTestCase;

/**
 * Feature coverage for POST /api/ird/pan-search.
 *
 * The endpoint shells out to a Playwright sidecar; the service is swapped for
 * a stub so the HTTP contract (validation, status codes, payload) is tested
 * without launching a browser.
 */
class IrdPanSearchTest extends TenantTestCase
{
    public function test_rejects_a_pan_with_an_invalid_format(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/ird/pan-search', ['pan' => '123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pan');
    }

    public function test_rejects_a_missing_pan(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/ird/pan-search', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pan');
    }

    public function test_returns_a_found_pan_record(): void
    {
        $this->mock(IrdPanService::class, function ($mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->with('100000001')
                ->andReturn([
                    'success' => true,
                    'data' => [
                        'panDetails' => [[
                            'pan' => '100000001',
                            'trade_Name_Eng' => 'Acme Traders',
                            'trade_Name_Nep' => 'एक्मे ट्रेडर्स',
                            'account_Status' => 'A',
                        ]],
                    ],
                ]);
        });

        $this->actingAsManagementUser()
            ->postJson('/api/ird/pan-search', ['pan' => '100000001'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.panDetails.0.trade_Name_Eng', 'Acme Traders');
    }

    public function test_returns_404_when_the_pan_is_not_found(): void
    {
        $this->mock(IrdPanService::class, function ($mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn(['success' => false, 'error' => 'PAN not found in IRD records']);
        });

        $this->actingAsManagementUser()
            ->postJson('/api/ird/pan-search', ['pan' => '999999999'])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'PAN not found in IRD records');
    }

    public function test_requires_authentication(): void
    {
        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->postJson('/api/ird/pan-search', ['pan' => '100000001'])
            ->assertUnauthorized();
    }
}
