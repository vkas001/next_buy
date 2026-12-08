<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$tenant = Tenant::query()->first();
tenancy()->initialize($tenant);

// Clone central config to tenant so we can inspect the company DB schema.
$cfg = config('database.connections.central');
$cfg['database'] = 'ibiz_tenant1_c1';
config(['database.connections.company' => $cfg]);
DB::purge('company');

echo 'company DB default: '.config('database.default').PHP_EOL;

// Force Schema to use the company connection explicitly.
echo 'companies table exists (company conn): '.var_export(Schema::connection('company')->hasTable('companies'), true).PHP_EOL;
echo 'migrations table exists (company conn): '.var_export(Schema::connection('company')->hasTable('migrations'), true).PHP_EOL;

try {
    $cnt = collect(DB::connection('company')->select('SELECT COUNT(*) AS c FROM companies'))->first()->c;
    echo "company rows: {$cnt}".PHP_EOL;
} catch (Throwable $e) {
    echo 'companies query failed: '.$e->getMessage().PHP_EOL;
}
