<?php

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Manufacturing vertical — company-tier routes under
 * api/company/manufacturing/*: BOM CRUD with nested lines, production order
 * creation from a BOM, the server-enforced lifecycle, and over-production
 * rejection.
 */
class ManufacturingModuleApiTest extends TenantTestCase
{
    use InteractsWithManufacturingCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installManufacturingModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $lines
     * @return array<string, mixed>
     */
    private function createBom(string $code = 'BOM-WIDGET', ?array $lines = null): array
    {
        $response = $this->authCompany()->postJson('/api/company/manufacturing/boms', [
            'name' => 'Widget',
            'code' => $code,
            'product_item_id' => 501,
            'output_quantity' => 2,
            'lines' => $lines ?? [
                ['component_item_id' => 11, 'description' => 'Steel', 'quantity' => 1.5, 'unit_cost_minor' => 2500],
                ['component_item_id' => 12, 'description' => 'Paint', 'quantity' => 0.25, 'unit_cost_minor' => 800],
            ],
        ]);

        $response->assertCreated();

        return (array) $response->json('data');
    }

    public function test_bom_crud_with_lines(): void
    {
        $created = $this->createBom();

        $this->assertSame('BOM-WIDGET', $created['code']);
        $this->assertCount(2, $created['lines']);

        $id = $created['id'];

        $this->authCompany()->getJson("/api/company/manufacturing/boms/{$id}")
            ->assertOk()
            ->assertJsonPath('data.code', 'BOM-WIDGET')
            ->assertJsonCount(2, 'data.lines');

        $this->authCompany()->getJson('/api/company/manufacturing/boms')
            ->assertOk()
            ->assertJsonFragment(['code' => 'BOM-WIDGET']);

        // The code is unique.
        $this->authCompany()->postJson('/api/company/manufacturing/boms', [
            'name' => 'Duplicate',
            'code' => 'BOM-WIDGET',
        ])->assertStatus(422)->assertJsonValidationErrors('code');

        // Update replaces the nested line set.
        $this->authCompany()->putJson("/api/company/manufacturing/boms/{$id}", [
            'name' => 'Widget v2',
            'lines' => [
                ['description' => 'Alloy', 'quantity' => 3, 'unit_cost_minor' => 1000],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Widget v2')
            ->assertJsonCount(1, 'data.lines');

        $this->authCompany()->deleteJson("/api/company/manufacturing/boms/{$id}")->assertOk();
        $this->authCompany()->getJson("/api/company/manufacturing/boms/{$id}")->assertNotFound();
    }

    public function test_production_order_lifecycle_create_start_produce_complete(): void
    {
        $bomId = $this->createBom()['id'];

        $create = $this->authCompany()->postJson('/api/company/manufacturing/production-orders', [
            'bom_id' => $bomId,
            'quantity_planned' => 10,
            'planned_start' => '2030-01-01',
            'planned_end' => '2030-01-05',
        ]);

        $create->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->assertStringStartsWith('MO', (string) $create->json('data.order_no'));

        $id = $create->json('data.id');

        // An illegal transition is rejected by the server.
        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/complete")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $first = $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/produce", [
            'quantity' => 6,
        ]);
        $first->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->assertSame(6.0, (float) $first->json('data.quantity_produced'));

        $second = $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/produce", [
            'quantity' => 4,
        ]);
        $second->assertOk();
        $this->assertSame(10.0, (float) $second->json('data.quantity_produced'));

        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_over_production_is_rejected(): void
    {
        $bomId = $this->createBom('BOM-OVER')['id'];

        $id = $this->authCompany()->postJson('/api/company/manufacturing/production-orders', [
            'bom_id' => $bomId,
            'quantity_planned' => 10,
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/start")->assertOk();

        // A single over-shot is rejected.
        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/produce", [
            'quantity' => 11,
        ])->assertStatus(422)->assertJsonValidationErrors('quantity');

        // Producing the full planned quantity is allowed...
        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/produce", [
            'quantity' => 10,
        ])->assertOk();

        // ...but any further amount beyond the tolerance is not.
        $this->authCompany()->postJson("/api/company/manufacturing/production-orders/{$id}/produce", [
            'quantity' => 0.5,
        ])->assertStatus(422)->assertJsonValidationErrors('quantity');
    }

    public function test_routes_are_registered_under_the_manufacturing_prefix(): void
    {
        $route = Route::getRoutes()->getByName('mfg-boms.index');

        $this->assertNotNull($route);
        $this->assertSame('api/company/manufacturing/boms', $route->uri());

        $this->authCompany()->getJson('/api/company/manufacturing/boms')->assertOk();
    }
}
