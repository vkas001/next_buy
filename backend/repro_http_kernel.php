<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';

// Boot the HTTP kernel the way a real request does.
$httpKernel = $app->make(Kernel::class);

// Build a fake GET /api request through the full middleware stack.
$request = Request::create('/api/tenant/companies/1/database/check', 'GET');

try {
    $response = $httpKernel->handle($request);
    echo 'HTTP status: '.$response->getStatusCode().PHP_EOL;
    echo 'Body: '.substr($response->getContent(), 0, 500).PHP_EOL;
} catch (Throwable $e) {
    echo 'EXCEPTION: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
    echo $e->getTraceAsString().PHP_EOL;
}

// Now test command resolution in this HTTP-booted context.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

try {
    Artisan::call('list', ['--raw' => true]);
    $out = Artisan::output();
    echo 'migrate listed: '.var_export(str_contains($out, 'migrate'), true).PHP_EOL;
} catch (Throwable $e) {
    echo 'list FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
}

try {
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => [database_path('migrations/tenant/00_foundation')],
        '--force' => true,
        '--realpath' => true,
    ]);
    echo 'migrate OK (exit 0)'.PHP_EOL;
} catch (Throwable $e) {
    echo 'migrate FAILED: '.get_class($e).' :: '.$e->getMessage().PHP_EOL;
}
