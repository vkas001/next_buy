<?php

namespace Ibiz\Modules\Sales\Database\Seeders;

use App\Models\Company;
use App\Support\Sales\SalesDocumentDefaults;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class SalesDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('sales_document_types') || ! Schema::hasTable('companies')) {
            return;
        }

        $defaults = app(SalesDocumentDefaults::class);

        foreach (Company::query()->get(['id']) as $company) {
            $defaults->ensureForCompany((int) $company->id);
        }
    }
}
