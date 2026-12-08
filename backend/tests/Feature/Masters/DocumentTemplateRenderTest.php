<?php

declare(strict_types=1);

namespace Tests\Feature\Masters;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Masters\Services\DocumentRenderService;
use Ibiz\Modules\Masters\Support\DocumentTemplateSampleData;
use Ibiz\Modules\Masters\Support\NumberToWordsNpr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * The single document rendering engine + document-template designer endpoints.
 *
 * Provisions a sqlite company database containing document_templates (the same
 * minimal, sqlite-safe migration set used by InventoryCatalogApiTest) so the
 * render endpoint can resolve a saved template.
 *
 * @group masters
 */
class DocumentTemplateRenderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected AppModule $mastersModule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installMastersModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_scalar_placeholders_are_substituted(): void
    {
        $html = $this->renderer()->render(
            'Hello {{ company.name }} ({{ document.number }})',
            ['company' => ['name' => 'Himalayan Traders'], 'document' => ['number' => 'INV-1']],
        );

        $this->assertSame('Hello Himalayan Traders (INV-1)', $html);
    }

    public function test_data_values_are_html_escaped(): void
    {
        $html = $this->renderer()->render('{{ name }}', ['name' => '<script>alert(1)</script>']);

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_unknown_placeholders_render_as_empty_string(): void
    {
        $html = $this->renderer()->render(
            'A{{ missing }}{{ company.also_missing }}B',
            ['company' => ['name' => 'Acme']],
        );

        $this->assertSame('AB', $html);
    }

    public function test_npr_amounts_use_lakh_and_crore_grouping(): void
    {
        $this->assertSame('One Lakh', NumberToWordsNpr::words(100000));
        $this->assertSame('One Crore', NumberToWordsNpr::words(10000000));
        $this->assertSame(
            'One Lakh Twenty Three Thousand Four Hundred and Fifty Six',
            NumberToWordsNpr::words(123456),
        );
        $this->assertSame('Rupees One Lakh Only', NumberToWordsNpr::amount(10000000));
    }

    public function test_fmt_helper_formats_minor_units(): void
    {
        $this->assertSame(
            '1,23,456.78',
            $this->renderer()->render('{{ fmt totals.grand_total }}', ['totals' => ['grand_total' => 12345678]]),
        );
    }

    public function test_each_loop_repeats_the_block_with_index(): void
    {
        $html = $this->renderer()->render(
            '<ul>{{#each items}}<li>{{ @index }}:{{ name }}={{ amount }}</li>{{/each}}</ul>',
            ['items' => [
                ['name' => 'Widget', 'amount' => 100],
                ['name' => 'Gadget', 'amount' => 200],
            ]],
        );

        $this->assertSame('<ul><li>0:Widget=100</li><li>1:Gadget=200</li></ul>', $html);
    }

    public function test_loop_supports_nested_paths_and_root_fallback(): void
    {
        $html = $this->renderer()->render(
            '{{#each items}}{{ currency }}{{ product.name }}-{{/each}}',
            [
                'currency' => 'Rs.',
                'items' => [
                    ['product' => ['name' => 'A']],
                    ['product' => ['name' => 'B']],
                ],
            ],
        );

        $this->assertSame('Rs.A-Rs.B-', $html);
    }

    public function test_preview_endpoint_renders_sample_data(): void
    {
        $sample = DocumentTemplateSampleData::for('invoice');

        $response = $this->authCompany()->postJson('/api/company/masters/document-templates/preview', [
            'header_template' => '<div class="header">{{ company.name }}</div>',
            'body_template' => '<p>{{ document.number }}</p>{{#each items}}<span>{{ name }}</span>{{/each}}',
            'footer_template' => '<div>{{ totals.in_words }}</div>',
            'config' => [
                'layout' => [
                    'paper_size' => 'A5',
                    'orientation' => 'portrait',
                    'margins' => ['top' => 8, 'bottom' => 8, 'left' => 6, 'right' => 6],
                ],
                'font' => ['family' => 'Georgia, serif', 'size' => '10px'],
                'colors' => ['primary' => '#155fa0'],
            ],
            'sample' => 'invoice',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.output', 'html')
            ->assertJsonPath('data.sample', 'invoice');

        $html = (string) $response->json('data.html');

        $this->assertStringContainsString($sample['company']['name'], $html);
        $this->assertStringContainsString($sample['document']['number'], $html);
        $this->assertStringContainsString($sample['items'][0]['name'], $html);
        $this->assertStringContainsString('@page', $html);
        $this->assertStringContainsString('A5 portrait', $html);
    }

    public function test_preview_endpoint_validates_payload(): void
    {
        $this->authCompany()->postJson('/api/company/masters/document-templates/preview', [
            'sample' => 'not-a-dataset',
        ])->assertStatus(422);

        $this->authCompany()->postJson('/api/company/masters/document-templates/preview', [
            'sample' => 'invoice',
        ])->assertStatus(422);
    }

    public function test_saved_template_can_be_rendered(): void
    {
        $sample = DocumentTemplateSampleData::for('invoice');

        $id = DB::connection('company')->table('document_templates')->insertGetId([
            'name' => 'Render Test Template',
            'description' => null,
            'is_default' => false,
            'config' => json_encode(['layout' => ['paper_size' => 'A4']]),
            'header_template' => '<div>{{ company.name }}</div>',
            'body_template' => '<div>{{ document.number }}</div>',
            'footer_template' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->authCompany()->getJson(
            "/api/company/masters/document-templates/{$id}/render?sample=invoice"
        );

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.output', 'html')
            ->assertJsonPath('data.sample', 'invoice');

        $html = (string) $response->json('data.html');

        $this->assertStringContainsString($sample['company']['name'], $html);
        $this->assertStringContainsString($sample['document']['number'], $html);
    }

    public function test_placeholders_endpoint_returns_groups_and_sample_data(): void
    {
        $response = $this->authCompany()->getJson(
            '/api/company/masters/document-templates/placeholders?sample=invoice'
        );

        $response->assertOk()->assertJsonPath('success', true);

        $this->assertSame(DocumentTemplateSampleData::keys(), $response->json('data.samples'));

        $groups = $response->json('data.groups');
        $this->assertIsArray($groups);

        $labels = array_column($groups, 'label');
        $this->assertContains('Document', $labels);
        $this->assertContains('Company', $labels);
        $this->assertContains('Party', $labels);
        $this->assertContains('Items (loop block)', $labels);
        $this->assertContains('Totals', $labels);
        $this->assertContains('Copy', $labels);

        $sampleData = $response->json('data.sample_data');
        $this->assertSame('INV-2082-000123', $sampleData['document']['number']);
        $this->assertSame('Himalayan Traders Pvt. Ltd.', $sampleData['company']['name']);
        $this->assertArrayHasKey('in_words', $sampleData['totals']);

        $this->authCompany()->getJson(
            '/api/company/masters/document-templates/placeholders?sample=unknown'
        )->assertStatus(422);
    }

    private function renderer(): DocumentRenderService
    {
        return app(DocumentRenderService::class);
    }

    private function installMastersModule(): void
    {
        $this->mastersModule = AppModule::create([
            'key' => 'masters',
            'module_key' => 'masters',
            'display_name' => 'Masters',
            'component_name' => 'MastersCore',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/masters/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->mastersModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    private function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    /**
     * Provision the sqlite-compatible company subset needed for
     * document_templates (mirrors InventoryCatalogApiTest).
     */
    private function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        // Start every test from a clean company database — a leftover file
        // from an interrupted run would otherwise collide on migrate.
        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

        touch($dbPath);

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                base_path('packages/modules/masters/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    private function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }
}
