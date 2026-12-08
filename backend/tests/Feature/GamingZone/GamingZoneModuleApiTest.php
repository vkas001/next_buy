<?php

declare(strict_types=1);

namespace Tests\Feature\GamingZone;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Company-tier gaming-zone API: station CRUD, the timed session lifecycle
 * (start frees→in_use, end computes the integer amount and debits a linked
 * member balance), member top-up and route registration.
 */
class GamingZoneModuleApiTest extends TenantTestCase
{
    use InteractsWithGamingZoneCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installGamingZoneModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_under_the_module_prefix(): void
    {
        $expected = [
            'gz-stations.index',
            'gz-stations.store',
            'gz-stations.show',
            'gz-stations.update',
            'gz-stations.destroy',
            'gz-members.index',
            'gz-members.store',
            'gz-members.show',
            'gz-members.update',
            'gz-members.destroy',
            'gz-members.top-up',
            'gz-sessions.index',
            'gz-sessions.store',
            'gz-sessions.show',
            'gz-sessions.end',
            'gz-sessions.cancel',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $stationStore = Route::getRoutes()->getByName('gz-stations.store');
        $this->assertNotNull($stationStore);
        $this->assertSame('api/company/gaming-zone/stations', $stationStore->uri());
        $this->assertContains('module.enabled:gaming-zone', $stationStore->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $stationStore->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $stationStore->gatherMiddleware());
        $this->assertContains('permission:gz_station:create', $stationStore->gatherMiddleware());

        $sessionStart = Route::getRoutes()->getByName('gz-sessions.store');
        $this->assertNotNull($sessionStart);
        $this->assertContains('permission:gz_session:start', $sessionStart->gatherMiddleware());

        $this->assertTrue(Schema::connection('company')->hasTable('gz_stations'));
        $this->assertTrue(Schema::connection('company')->hasTable('gz_members'));
        $this->assertTrue(Schema::connection('company')->hasTable('gz_sessions'));
    }

    public function test_station_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/gaming-zone/stations', [
            'name' => 'PC Station 1',
            'code' => 'PC-01',
            'station_type' => 'pc',
            'hourly_rate_minor' => 10000,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.code', 'PC-01');
        $create->assertJsonPath('data.hourly_rate_minor', 10000);
        $create->assertJsonPath('data.status', 'free');
        $id = (int) $create->json('data.id');

        $this->authCompany()->getJson('/api/company/gaming-zone/stations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->authCompany()->putJson('/api/company/gaming-zone/stations/'.$id, [
            'name' => 'PC Station One',
            'code' => 'PC-01',
            'station_type' => 'pc',
            'hourly_rate_minor' => 12000,
        ])->assertOk()->assertJsonPath('data.hourly_rate_minor', 12000);

        $this->authCompany()->getJson('/api/company/gaming-zone/stations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.name', 'PC Station One');

        $this->authCompany()->deleteJson('/api/company/gaming-zone/stations/'.$id)
            ->assertOk();

        $this->authCompany()->getJson('/api/company/gaming-zone/stations/'.$id)
            ->assertNotFound();
    }

    public function test_start_session_marks_station_in_use_and_snapshots_rate(): void
    {
        $stationId = $this->createStation('Console A', 'CON-01', 'console', 8000);

        $start = $this->authCompany()->postJson('/api/company/gaming-zone/sessions', [
            'station_id' => $stationId,
        ]);

        $start->assertCreated();
        $start->assertJsonPath('data.status', 'active');
        $start->assertJsonPath('data.rate_per_hour_minor', 8000);
        $start->assertJsonPath('data.amount_minor', 0);

        $this->authCompany()->getJson('/api/company/gaming-zone/stations/'.$stationId)
            ->assertOk()
            ->assertJsonPath('data.status', 'in_use');

        // Starting a second session on the same busy station is rejected.
        $this->authCompany()->postJson('/api/company/gaming-zone/sessions', [
            'station_id' => $stationId,
        ])->assertStatus(422)->assertJsonValidationErrors('station_id');
    }

    public function test_end_session_computes_amount_and_debits_linked_member_balance(): void
    {
        $memberId = $this->createMember('M-001', 'Alice');
        $stationId = $this->createStation('VR Pod', 'VR-01', 'vr', 10000);

        $this->authCompany()->postJson('/api/company/gaming-zone/members/'.$memberId.'/top-up', [
            'amount_minor' => 100000,
        ])->assertOk()->assertJsonPath('data.balance_minor', 100000);

        $start = $this->authCompany()->postJson('/api/company/gaming-zone/sessions', [
            'station_id' => $stationId,
            'member_id' => $memberId,
            'started_at' => '2026-09-28T10:00:00+00:00',
        ]);

        $start->assertCreated();
        $sessionId = (int) $start->json('data.id');

        // 90 minutes at 10000 minor/hour => ceil(90/60 * 10000) = 15000.
        $end = $this->authCompany()->postJson('/api/company/gaming-zone/sessions/'.$sessionId.'/end', [
            'ended_at' => '2026-09-28T11:30:00+00:00',
        ]);

        $end->assertOk();
        $end->assertJsonPath('data.status', 'ended');
        $end->assertJsonPath('data.amount_minor', 15000);

        $this->authCompany()->getJson('/api/company/gaming-zone/members/'.$memberId)
            ->assertOk()
            ->assertJsonPath('data.balance_minor', 85000);

        $this->authCompany()->getJson('/api/company/gaming-zone/stations/'.$stationId)
            ->assertOk()
            ->assertJsonPath('data.status', 'free');
    }

    public function test_session_and_top_up_post_to_the_ledger(): void
    {
        $memberId = $this->createMember('M-002', 'Bob');
        $stationId = $this->createStation('Racing Rig', 'RC-01', 'pc', 10000);

        $this->authCompany()->postJson("/api/company/gaming-zone/members/{$memberId}/top-up", [
            'amount_minor' => 100000,
        ])->assertOk();

        $company = DB::connection('company');
        $advance = (int) $company->table('company_accounts')->where('code', 'ADVANCE_FROM_CUSTOMERS')->value('id');
        $cash = (int) $company->table('company_accounts')->where('code', 'CASH')->value('id');
        $revenue = (int) $company->table('company_accounts')->where('code', 'SERVICE_SALES')->value('id');

        // Top-up → Dr cash / Cr member prepaid liability.
        $topUpVoucher = $company->table('vouchers')->where('source_type', 'gz_member_topup')->first();
        $this->assertNotNull($topUpVoucher, 'The member top-up did not post a ledger voucher.');

        $topUpDetails = $company->table('voucher_details')->where('voucher_id', $topUpVoucher->id)->get();
        $this->assertTrue($topUpDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $cash && $d->type === 'D'
        ), 'The top-up voucher is missing the cash debit.');
        $this->assertTrue($topUpDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $advance && $d->type === 'C'
        ), 'The top-up voucher is missing the prepaid-liability credit.');

        // Session end → Dr member prepaid liability / Cr revenue.
        $sessionId = (int) $this->authCompany()->postJson('/api/company/gaming-zone/sessions', [
            'station_id' => $stationId,
            'member_id' => $memberId,
            'started_at' => '2026-09-28T10:00:00+00:00',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/gaming-zone/sessions/{$sessionId}/end", [
            'ended_at' => '2026-09-28T11:00:00+00:00',
        ])->assertOk();

        $sessionVoucher = $company->table('vouchers')
            ->where('source_type', 'gz_session')->where('source_id', $sessionId)->first();
        $this->assertNotNull($sessionVoucher, 'The session did not post a ledger voucher.');

        $sessionDetails = $company->table('voucher_details')->where('voucher_id', $sessionVoucher->id)->get();
        $this->assertTrue($sessionDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $advance && $d->type === 'D'
        ), 'The session voucher is missing the prepaid-liability debit.');
        $this->assertTrue($sessionDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $revenue && $d->type === 'C'
        ), 'The session voucher is missing the revenue credit.');

        // A second top-up posts its own voucher (not deduped by member).
        $this->authCompany()->postJson("/api/company/gaming-zone/members/{$memberId}/top-up", [
            'amount_minor' => 5000,
        ])->assertOk();

        $this->assertSame(2, $company->table('vouchers')->where('source_type', 'gz_member_topup')->count());
    }

    public function test_cancel_session_frees_the_station_without_billing(): void
    {
        $stationId = $this->createStation('Table 3', 'TBL-03', 'table', 5000);

        $start = $this->authCompany()->postJson('/api/company/gaming-zone/sessions', [
            'station_id' => $stationId,
        ]);
        $start->assertCreated();
        $sessionId = (int) $start->json('data.id');

        $this->authCompany()->postJson('/api/company/gaming-zone/sessions/'.$sessionId.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.amount_minor', 0);

        $this->authCompany()->getJson('/api/company/gaming-zone/stations/'.$stationId)
            ->assertOk()
            ->assertJsonPath('data.status', 'free');
    }

    private function createStation(string $name, string $code, string $type, int $rateMinor): int
    {
        $response = $this->authCompany()->postJson('/api/company/gaming-zone/stations', [
            'name' => $name,
            'code' => $code,
            'station_type' => $type,
            'hourly_rate_minor' => $rateMinor,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function createMember(string $membershipNo, string $name): int
    {
        $response = $this->authCompany()->postJson('/api/company/gaming-zone/members', [
            'membership_no' => $membershipNo,
            'name' => $name,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.balance_minor', 0);

        return (int) $response->json('data.id');
    }
}
