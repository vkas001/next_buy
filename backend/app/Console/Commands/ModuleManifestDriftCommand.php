<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Modules\ModuleManifestParser;
use App\Support\Modules\ModuleRegistryInspector;
use Database\Seeders\AppModuleSeeder;
use Illuminate\Console\Command;

/**
 * Verify the DB `app_modules` registry matches its two sources of truth:
 * the shell/system list ({@see AppModuleSeeder::SYSTEM_APPS}) and every module
 * manifest (packages/modules/<key>/payloads/module.yaml). Non-zero exit on drift.
 */
class ModuleManifestDriftCommand extends Command
{
    protected $signature = 'manifest:drift {--json : Output the drift report as JSON}';

    protected $description = 'Check that app_modules is in sync with the seeder + module manifests.';

    public function handle(ModuleManifestParser $parser, ModuleRegistryInspector $inspector): int
    {
        $report = $inspector->drift($parser);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['clean'] ? self::SUCCESS : self::FAILURE;
        }

        $this->info(sprintf(
            'Checked %d expected rows against %d active registry rows.',
            $report['expected'],
            $report['actual'],
        ));

        foreach (['missing', 'extra', 'mismatched'] as $section) {
            foreach ($report[$section] as $row) {
                $this->error("  {$section}: {$row}");
            }
        }

        if ($report['clean']) {
            $this->info('manifest:drift OK — registry matches the seeder + manifests.');

            return self::SUCCESS;
        }

        $this->error('manifest:drift FAILED — registry is out of sync.');

        return self::FAILURE;
    }
}
