<?php

declare(strict_types=1);

namespace Tests\Feature\Masters;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Ibiz\Modules\Masters\Models\DocumentNumberEvent;
use Ibiz\Modules\Masters\Models\DocumentNumberSequence;
use Ibiz\Modules\Masters\Services\DocumentNumberSequenceService;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Ibiz\Modules\Masters\Support\Numbering\NumberingRegistry;
use Tests\Feature\Parties\InteractsWithPartiesCompany;
use Tests\TenantTestCase;

/**
 * Registry-driven document numbering.
 *
 * Types come from module `payloads/numbering.yaml` (never hardcoded); allocation
 * is transactional and gapless, and every issued number appends an immutable
 * event. Reuses the company-database harness from the parties tests.
 */
class DocumentNumberingTest extends TenantTestCase
{
    use InteractsWithPartiesCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPartiesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->seedNumberingCatalog();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_the_registry_discovers_types_from_module_manifests(): void
    {
        $definitions = (new NumberingRegistry)->definitions();

        $this->assertArrayHasKey('sales.invoice', $definitions);
        $this->assertArrayHasKey('purchase.bill', $definitions);
        $this->assertArrayHasKey('accounting.voucher', $definitions);

        $this->assertSame('sales', $definitions['sales.invoice']['module_key']);

        // Manual sales documents have no terminal_id, so the sequence must not
        // require a terminal scope — otherwise every non-POS invoice fails to
        // number. POS receipts still fall back to a terminal-specific sequence.
        $this->assertFalse((bool) $definitions['sales.invoice']['required']);
        $this->assertContains('tax_invoice', array_column($definitions['sales.invoice']['series'], 'key'));
    }

    public function test_numbers_are_allocated_gaplessly_and_recorded(): void
    {
        [$first, $second] = $this->withinCompany(function (): array {
            $service = app(DocumentNumberService::class);

            return [
                $service->allocate($this->context('sales.invoice', 'tax_invoice')),
                $service->allocate($this->context('sales.invoice', 'tax_invoice')),
            ];
        });

        $this->assertNotSame($first, $second);

        $this->withinCompany(function (): void {
            $sequence = DocumentNumberSequence::query()->firstOrFail();

            $this->assertSame(3, (int) $sequence->next_number);
            $this->assertSame(2, DocumentNumberEvent::query()->where('status', DocumentNumberEvent::STATUS_ISSUED)->count());
            $this->assertSame(
                [1, 2],
                DocumentNumberEvent::query()->orderBy('number_value')->pluck('number_value')->all()
            );
        });

        $this->assertStringContainsString('1', $first);
        $this->assertStringContainsString('2', $second);
    }

    public function test_preview_does_not_consume_a_number(): void
    {
        $this->withinCompany(function (): void {
            $service = app(DocumentNumberService::class);

            $preview = $service->previewNextNumber($this->context('sales.invoice', 'tax_invoice'));

            // A preview is read-only: no sequence row, no event.
            $this->assertSame(0, DocumentNumberEvent::query()->count());
            $this->assertSame(0, DocumentNumberSequence::query()->count());

            $allocated = $service->allocate($this->context('sales.invoice', 'tax_invoice'));

            $this->assertSame($preview, $allocated);
        });
    }

    public function test_cancellation_appends_an_event_without_reusing_the_number(): void
    {
        $number = $this->withinCompany(fn (): string => app(DocumentNumberService::class)
            ->allocate($this->context('sales.invoice', 'tax_invoice')));

        $this->withinCompany(function () use ($number): void {
            app(DocumentNumberService::class)->cancel($number);

            $this->assertSame(2, DocumentNumberEvent::query()->count());
            $this->assertSame(
                1,
                DocumentNumberEvent::query()->where('status', DocumentNumberEvent::STATUS_CANCELLED)->count()
            );
        });
    }

    public function test_fiscal_year_rollover_clones_into_the_next_year_and_locks_the_old(): void
    {
        $result = $this->withinCompany(function (): array {
            $service = app(DocumentNumberService::class);
            $service->allocate($this->context('sales.invoice', 'tax_invoice')); // FY 1 only

            return $service->rolloverFiscalYear(1, 2);
        });

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['locked']);

        $this->withinCompany(function (): void {
            $old = DocumentNumberSequence::query()->where('fiscal_year_id', 1)->firstOrFail();
            $new = DocumentNumberSequence::query()->where('fiscal_year_id', 2)->firstOrFail();

            $this->assertTrue((bool) $old->is_locked);
            $this->assertSame(2, (int) $old->next_number);
            $this->assertSame(1, (int) $new->next_number);
            $this->assertFalse((bool) $new->is_locked);
        });
    }

    public function test_the_ledger_reports_gaps_between_issued_numbers(): void
    {
        $this->withinCompany(function (): void {
            app(DocumentNumberService::class)->allocate($this->context('sales.invoice', 'tax_invoice'));

            // Simulate a burn (crash between consume and print): the counter
            // advances without an issuance event, leaving number 2 unused.
            DocumentNumberSequence::query()->firstOrFail()->update(['next_number' => 3]);
            $sequence = DocumentNumberSequence::query()->firstOrFail();

            $ledger = app(DocumentNumberSequenceService::class)->ledger($sequence);

            $this->assertSame(1, $ledger['issued_count']);
            $this->assertSame([2], $ledger['gaps']);
        });
    }

    public function test_a_sequence_can_be_created_through_the_api(): void
    {
        $response = $this->authCompany()->postJson('/api/tenant/document-number-sequences', [
            'numbering_type_key' => 'sales.invoice',
            'series' => 'tax_invoice',
            'sequence_format' => '{BRANCH_CODE}-{TERMINAL_CODE}-{FY_CODE}-{NUMBER}',
            'next_number' => 1,
            'padding' => 4,
            'is_locked' => false,
            'is_active' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.numbering_type_key', 'sales.invoice');
        $response->assertJsonPath('data.series', 'tax_invoice');
    }

    public function test_an_unknown_numbering_type_is_rejected(): void
    {
        // The catalog rule must resolve on the company connection (the catalog
        // lives there) — a raw table rule would hit the tenant database.
        $this->authCompany()
            ->postJson('/api/tenant/document-number-sequences', [
                'numbering_type_key' => 'does.not.exist',
                'sequence_format' => '{NUMBER}',
                'next_number' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('numbering_type_key');
    }

    public function test_the_types_endpoint_returns_the_catalog(): void
    {
        $response = $this->authCompany()->getJson('/api/tenant/document-number-sequences/types');

        $response->assertOk();
        $keys = array_column($response->json('data'), 'key');

        $this->assertContains('sales.invoice', $keys);
        $this->assertContains('purchase.bill', $keys);
    }

    private function seedNumberingCatalog(): void
    {
        $this->withinCompany(function (): void {
            (new NumberingTypeSeeder)->run();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function context(string $typeKey, ?string $series): array
    {
        return [
            'numbering_type_key' => $typeKey,
            'branch_id' => 1,
            'terminal_id' => 1,
            'fiscal_year_id' => 1,
            'series' => $series,
        ];
    }

    /**
     * Run a callback with an active company context.
     */
    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
