<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$cfg = config('database.connections.central');
$cfg['database'] = 'ibiz_tenant1';
config(['database.connections.tenant' => $cfg]);
DB::purge('tenant');

$tables = collect(DB::connection('tenant')->select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0])->sort()->values();
echo 'TENANT DB tables ('.count($tables).'):'.PHP_EOL;
echo $tables->implode(', ').PHP_EOL.PHP_EOL;

echo 'has companies: '.var_export($tables->contains('companies'), true).PHP_EOL;
echo 'has branches: '.var_export($tables->contains('branches'), true).PHP_EOL;
echo 'has currencies: '.var_export($tables->contains('currencies'), true).PHP_EOL;
echo 'has fiscal_years: '.var_export($tables->contains('fiscal_years'), true).PHP_EOL;
echo 'has accounts: '.var_export($tables->contains('accounts'), true).PHP_EOL;
echo 'has account_groups: '.var_export($tables->contains('account_groups'), true).PHP_EOL;
echo 'has users: '.var_export($tables->contains('users'), true).PHP_EOL;
echo 'has tax_settings: '.var_export($tables->contains('tax_settings'), true).PHP_EOL;

$migs = collect(DB::connection('tenant')->select('SELECT migration FROM migrations ORDER BY id'))->pluck('migration');
echo PHP_EOL.'TENANT DB applied migrations ('.count($migs).'):'.PHP_EOL;
echo $migs->implode(PHP_EOL);
