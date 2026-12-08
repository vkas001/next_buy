<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\NumberingType;
use Ibiz\Modules\Masters\Support\Numbering\NumberingRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Syncs the numbering type catalog from every module's `payloads/numbering.yaml`
 * into the company database. Replaces the old hand-maintained sequence seeder:
 * adding a module or a series is a manifest change only.
 */
class NumberingTypeSeeder extends Seeder
{
    public function run(): void
    {
        // The catalog lives in the company database; a bare hasTable() would
        // check the default connection, which is not the company DB while a
        // tenant context is active.
        if (! Schema::connection('company')->hasTable('numbering_types')) {
            return;
        }

        foreach ((new NumberingRegistry)->definitions() as $definition) {
            // Catalog rows live in the company database; pin the connection so
            // the seeder is safe regardless of whether a company context has
            // been resolved yet.
            NumberingType::on('company')->updateOrCreate(
                ['key' => $definition['key']],
                [
                    'label' => $definition['label'],
                    'module_key' => $definition['module_key'],
                    'model' => $definition['model'],
                    'scopes' => $definition['scopes'],
                    'series' => $definition['series'],
                    'required' => (bool) $definition['required'],
                    'default_format' => $definition['default_format'],
                    'default_padding' => (int) $definition['default_padding'],
                    'reset_period' => $definition['reset_period'],
                    'is_active' => (bool) ($definition['is_active'] ?? true),
                ]
            );
        }
    }
}
