<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Modules\ModuleRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module registration is single-source: a manifest contributes one headless
 * module row (feature gating) plus any launcher windows declared under `apps`,
 * reconciled idempotently and tagged `managed_by = module:<key>`.
 */
class ModuleRegistrarTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return [
            'key' => 'demo',
            'name' => 'Demo Module',
            'version' => '1.0.0',
            'realms' => ['company'],
            'table_prefixes' => ['demo_'],
            'required_features' => ['demo:feature'],
            'install_scope' => 'company',
            'apps' => [
                ['key' => 'demo-one', 'display_name' => 'One', 'component_name' => 'DemoOne', 'realms' => ['company'], 'permission' => 'demo:view'],
                ['key' => 'demo-two', 'display_name' => 'Two', 'component_name' => 'DemoTwo', 'realms' => ['company']],
            ],
        ];
    }

    public function test_registers_a_headless_module_row_and_its_windows(): void
    {
        $module = app(ModuleRegistrar::class)->register('demo', $this->manifest());

        $this->assertNull($module->component_name);
        $this->assertSame('module:demo', $module->managed_by);
        $this->assertSame(['demo:feature'], $module->required_features);

        $this->assertDatabaseHas('app_modules', [
            'key' => 'demo-one',
            'component_name' => 'DemoOne',
            'module_key' => 'demo',
            'managed_by' => 'module:demo',
        ]);
        $this->assertDatabaseHas('app_modules', [
            'key' => 'demo-two',
            'component_name' => 'DemoTwo',
            'module_key' => 'demo',
        ]);
    }

    public function test_reregistering_is_idempotent_and_drops_removed_windows(): void
    {
        $registrar = app(ModuleRegistrar::class);
        $registrar->register('demo', $this->manifest());
        $registrar->register('demo', $this->manifest());

        $this->assertSame(1, AppModule::query()->where('component_name', 'DemoOne')->count());

        $manifest = $this->manifest();
        $manifest['apps'] = [$manifest['apps'][0]]; // drop demo-two
        $registrar->register('demo', $manifest);

        $this->assertFalse((bool) AppModule::query()->where('key', 'demo-two')->value('is_active'));
    }

    public function test_windows_scope_excludes_headless_rows(): void
    {
        app(ModuleRegistrar::class)->register('demo', $this->manifest());

        $keys = AppModule::query()->windows()->pluck('key')->all();

        $this->assertContains('demo-one', $keys);
        $this->assertNotContains('demo', $keys);
    }

    public function test_parser_accepts_apps_and_a_null_component_name(): void
    {
        $parser = app(ModuleManifestParser::class);
        $base = sys_get_temp_dir().'/ibiz-manifest-'.uniqid();
        @mkdir($base.'/payloads', 0777, true);

        file_put_contents($base.'/payloads/module.yaml', <<<'YAML'
        key: demo
        name: Demo Module
        component_name: null
        version: 1.0.0
        realms:
          - company
        table_prefixes:
          - demo_
        install_scope: company
        apps:
          - key: demo-one
            display_name: One
            component_name: DemoOne
            realms:
              - company
        YAML);

        $parsed = $parser->parse($base);

        $this->assertNull($parsed['component_name']);
        $this->assertSame('demo-one', $parsed['apps'][0]['key']);
        $this->assertSame(['company'], $parsed['apps'][0]['realms']);

        @unlink($base.'/payloads/module.yaml');
        @rmdir($base.'/payloads');
        @rmdir($base);
    }
}
