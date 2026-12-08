<?php

declare(strict_types=1);

namespace Tests\Feature\Hospitality;

use App\Services\Modules\ModuleManifestParser;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Services\SalesDocumentService;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Hospitality / hotel vertical — company-tier API. Exercises the route group
 * under api/company/hospitality: catalogue CRUD, folio open/post/close with
 * server-recomputed totals, and route/permission registration.
 */
class HospitalityModuleApiTest extends TenantTestCase
{
    use InteractsWithHospitalityCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installHospitalityModule();
        $this->grantHospitalityPermissions();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function seedRoomType(): int
    {
        $response = $this->authCompany()->postJson('/api/company/hospitality/room-types', [
            'name' => 'Deluxe',
            'code' => 'DLX',
            'base_rate_minor' => 750000,
            'capacity' => 2,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function seedRoom(int $roomTypeId, string $number = '101'): int
    {
        $response = $this->authCompany()->postJson('/api/company/hospitality/rooms', [
            'room_type_id' => $roomTypeId,
            'number' => $number,
            'floor' => '1',
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_module_manifest_is_valid_and_permissions_are_declared(): void
    {
        $base = base_path('packages/modules/hospitality');

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('hospitality', $manifest['key']);
        $this->assertSame('Hospitality', $manifest['name']);
        $this->assertSame(['company'], $manifest['realms']);
        $this->assertSame('TenantHospitality', $manifest['component_name']);
        $this->assertSame('company', $manifest['install_scope']);
        $this->assertSame(['hotel_'], $manifest['table_prefixes']);
        $this->assertTrue($manifest['has_company_migrations']);
        $this->assertFalse($manifest['has_tenant_migrations']);
        $this->assertFalse($manifest['has_central_migrations']);

        $permissions = app(ModuleManifestParser::class)->parsePermissions($base);

        $this->assertContains('hotel_room_type:view', $permissions);
        $this->assertContains('hotel_folio:add_line', $permissions);
        $this->assertContains('hotel_folio:close', $permissions);
    }

    public function test_routes_are_registered_under_the_hospitality_prefix(): void
    {
        $route = Route::getRoutes()->getByName('hospitality.folios.index');

        $this->assertNotNull($route);
        $this->assertSame('api/company/hospitality', $route->uri());

        $middleware = $route->gatherMiddleware();
        $this->assertContains('auth:api', $middleware);
        $this->assertContains('module.enabled:hospitality', $middleware);
        $this->assertContains('permission:hotel_folio:view', $middleware);

        // Unauthenticated access must not resolve the route as missing.
        $this->assertNotEquals(404, $this->getJson('/api/company/hospitality')->getStatusCode());
    }

    public function test_catalogs_crud_is_functional(): void
    {
        $roomTypeId = $this->seedRoomType();

        $this->authCompany()->getJson('/api/company/hospitality/room-types')
            ->assertOk()
            ->assertJsonFragment(['code' => 'DLX']);

        $roomId = $this->seedRoom($roomTypeId);

        $ratePlan = $this->authCompany()->postJson('/api/company/hospitality/rate-plans', [
            'room_type_id' => $roomTypeId,
            'name' => 'Seasonal',
            'price_minor' => 800000,
            'valid_from' => '2030-01-01',
            'valid_to' => '2030-03-31',
        ]);
        $ratePlan->assertCreated()->assertJsonFragment(['name' => 'Seasonal']);

        $this->authCompany()->getJson('/api/company/hospitality/rooms/'.$roomId)
            ->assertOk()
            ->assertJsonFragment(['number' => '101']);

        $this->authCompany()->putJson('/api/company/hospitality/rooms/'.$roomId, [
            'room_type_id' => $roomTypeId,
            'number' => '101',
            'floor' => '1',
            'status' => 'maintenance',
        ])->assertOk()->assertJsonFragment(['status' => 'maintenance']);

        $this->authCompany()->deleteJson('/api/company/hospitality/rate-plans/'.$ratePlan->json('data.id'))
            ->assertOk();
    }

    public function test_open_folio_add_lines_and_close_recomputes_total(): void
    {
        $roomTypeId = $this->seedRoomType();
        $roomId = $this->seedRoom($roomTypeId);

        $folio = $this->authCompany()->postJson('/api/company/hospitality', [
            'room_id' => $roomId,
            'guest_party_profile_id' => 4242,
            'reservation_id' => 77,
        ]);

        $folio->assertCreated();
        $folio->assertJsonPath('data.status', 'open');
        $folio->assertJsonPath('data.total_minor', 0);
        $this->assertStringStartsWith('F', (string) $folio->json('data.folio_no'));

        $folioId = (int) $folio->json('data.id');

        $first = $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/lines", [
            'description' => 'Room charge',
            'quantity' => 2,
            'unit_price_minor' => 5000,
        ]);
        $first->assertCreated();
        $this->assertSame(10000, $first->json('data.lines.0.amount_minor'));

        $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/lines", [
            'description' => 'Minibar',
            'quantity' => 1,
            'unit_price_minor' => 2500,
        ])->assertCreated();

        $closed = $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/close");
        $closed->assertOk();
        $closed->assertJsonPath('data.status', 'closed');
        $closed->assertJsonPath('data.total_minor', 12500);
        $this->assertNotNull($closed->json('data.closed_at'));

        // A closed folio rejects further charges.
        $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/lines", [
            'description' => 'Late checkout',
            'quantity' => 1,
            'unit_price_minor' => 1000,
        ])->assertStatus(422)->assertJsonValidationErrors('folio');
    }

    public function test_posting_a_closed_folio_sets_the_sales_document_id_when_sales_is_available(): void
    {
        $folioId = $this->openAndCloseFolio(12500);

        // Fake the sales module's public service: the integration boundary is
        // the container binding, so binding here proves "sales available".
        $fake = new class extends SalesDocumentService
        {
            /** @var array<string, mixed> */
            public array $captured = [];

            public function __construct() {}

            /**
             * @param  array<string, mixed>  $attributes
             * @param  array<int, array<string, mixed>>  $items
             */
            public function create(array $attributes, array $items, int $createdByUserId): SalesDocument
            {
                $this->captured = [
                    'attributes' => $attributes,
                    'items' => $items,
                    'created_by_user_id' => $createdByUserId,
                ];

                $document = new SalesDocument;
                $document->setAttribute('id', 9001);

                return $document;
            }
        };

        $this->app->instance(SalesDocumentService::class, $fake);

        $response = $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/post-invoice");

        $response->assertOk()->assertJsonPath('data.sales_document_id', 9001);

        // The folio total is mapped onto the document (as a document-level
        // sundry, since folio charges are free text, never SKUs).
        $this->assertSame(12500, $fake->captured['attributes']['bill_sundry_amount']);
        $this->assertSame($this->managementUser->id, $fake->captured['created_by_user_id']);
        $this->assertSame([], $fake->captured['items']);

        // Posting is idempotent — a second call leaves the stored id untouched
        // and never creates another document.
        $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/post-invoice")
            ->assertOk()
            ->assertJsonPath('data.sales_document_id', 9001);
    }

    public function test_posting_when_the_sales_provider_cannot_build_a_document_fails_loudly(): void
    {
        // The sales provider always binds SalesDocumentService, so the module is
        // "reachable" — but this test company database has no sales tables. The
        // post must NOT silently succeed: it surfaces a failure (5xx), never a
        // stored sales_document_id.
        $folioId = $this->openAndCloseFolio(5000);

        $response = $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/post-invoice");

        $this->assertGreaterThanOrEqual(500, $response->getStatusCode());

        $this->assertNull(
            $this->authCompany()->getJson("/api/company/hospitality/folios/{$folioId}")
                ->json('data.sales_document_id'),
        );
    }

    private function openAndCloseFolio(int $unitPriceMinor): int
    {
        $roomTypeId = $this->seedRoomType();
        $roomId = $this->seedRoom($roomTypeId);

        $folioId = (int) $this->authCompany()->postJson('/api/company/hospitality', [
            'room_id' => $roomId,
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/lines", [
            'description' => 'Room charge',
            'quantity' => 1,
            'unit_price_minor' => $unitPriceMinor,
        ])->assertCreated();

        $this->authCompany()->postJson("/api/company/hospitality/{$folioId}/close")->assertOk();

        return $folioId;
    }
}
