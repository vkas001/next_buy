<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalHeartbeatLog;
use App\Models\Tenant\Terminal\TerminalPrintJob;
use Tests\TenantTestCase;

/**
 * D18 — POS terminal client surface: heartbeat + the print-job queue
 * (claim-based poll, idempotent queueing).
 */
class PosTerminalOpsTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    private int $terminalId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $fixtures = $this->seedSalesPostingFixtures();
        $pos = $this->seedPosFixtures($fixtures);
        $this->terminalId = $pos['terminal_id'];
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_heartbeat_updates_the_terminal_and_logs(): void
    {
        $this->authCompany()->postJson("/api/company/sales/pos/terminals/{$this->terminalId}/heartbeat", [
            'status' => 'active',
            'cpu_usage' => 12.5,
            'ip_address' => '10.0.0.9',
        ])->assertCreated();

        $this->withinCompany(function (): void {
            $terminal = Terminal::query()->findOrFail($this->terminalId);
            $this->assertNotNull($terminal->last_heartbeat_at);
            $this->assertSame(1, TerminalHeartbeatLog::query()->count());
        });
    }

    public function test_queueing_a_print_job_is_idempotent_by_key(): void
    {
        $payload = [
            'job_type' => 'receipt',
            'content' => '<receipt/>',
            'idempotency_key' => 'pos-42-0001',
        ];

        $first = $this->authCompany()->postJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs", $payload);
        $first->assertCreated();

        $second = $this->authCompany()->postJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs", $payload);
        $second->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));

        $this->withinCompany(function (): void {
            $this->assertSame(1, TerminalPrintJob::query()->count());
        });
    }

    public function test_polling_claims_jobs_once(): void
    {
        foreach (['A', 'B'] as $i) {
            $this->authCompany()->postJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs", [
                'job_type' => 'receipt',
                'content' => "job-{$i}",
                'idempotency_key' => "key-{$i}",
            ])->assertCreated();
        }

        $first = $this->authCompany()->getJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs");
        $first->assertOk();
        $jobs = $first->json('data');
        $this->assertCount(2, $jobs);
        $this->assertSame('printing', $jobs[0]['status']);

        // Already claimed — a second poll returns nothing.
        $second = $this->authCompany()->getJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs");
        $this->assertCount(0, $second->json('data'));
    }

    public function test_completing_and_failing_a_print_job(): void
    {
        $job = $this->authCompany()->postJson("/api/company/sales/pos/terminals/{$this->terminalId}/print-jobs", [
            'job_type' => 'receipt',
            'content' => 'x',
        ])->json('data');

        $this->authCompany()->postJson("/api/company/sales/pos/print-jobs/{$job['id']}/complete", [
            'pages' => 1,
        ])->assertOk()->assertJsonPath('data.status', 'printed');

        $this->authCompany()->postJson("/api/company/sales/pos/print-jobs/{$job['id']}/fail", [
            'error' => 'Paper jam',
        ])->assertOk()->assertJsonPath('data.status', 'failed');
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
