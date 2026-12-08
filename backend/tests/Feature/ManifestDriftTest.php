<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Modules\ModuleManifestParser;
use App\Support\Modules\ModuleRegistryInspector;
use Database\Seeders\AppModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `app_modules` must stay in sync with the seeder (shell/system apps) and every
 * module manifest. This is the CI guard for single-source registration (F1-D).
 */
class ManifestDriftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(database_path(
            config('tenancy.database.prefix').'tenant-test'.config('tenancy.database.suffix')
        ));

        (new AppModuleSeeder)->run();
    }

    public function test_registry_matches_the_seeder_and_manifests(): void
    {
        $report = app(ModuleRegistryInspector::class)->drift(app(ModuleManifestParser::class));

        $this->assertTrue($report['clean'], 'Drift: '.json_encode($report));
    }

    public function test_manifest_drift_command_passes(): void
    {
        $this->artisan('manifest:drift')->assertExitCode(0);
    }
}
