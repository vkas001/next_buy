<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\DB;

trait EnsuresCompanyMirror
{
    /**
     * Insert the company reference row into the company database so the
     * operational seeders (which iterate companies) find a scope. The company
     * id is supplied by the provisioning flow via config. Idempotent —
     * safe to call from every company-tier seeder run.
     */
    protected function ensureCompanyMirror(): void
    {
        $companyId = config('tenant.company_id');

        if (! $companyId || ! DB::getSchemaBuilder()->hasTable('companies')) {
            return;
        }

        DB::table('companies')->updateOrInsert(
            ['id' => $companyId],
            [
                'name' => config('tenant.company_name', 'Company '.$companyId),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
