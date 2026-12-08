<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuthHealthCheck extends Command
{
    protected $signature = 'auth:health-check
                            {--provider=users : Central auth provider to check}
                            {--fix-passport-client : Create missing personal access client if not found}
                            {--json : Output as JSON}';

    protected $description = 'Check Passport and auth configuration health. Read-only by default.';

    private array $checks = [];

    private bool $allPass = true;

    public function handle(): int
    {
        $this->runChecks();

        $this->outputResults();

        return $this->allPass ? self::SUCCESS : self::FAILURE;
    }

    private function runChecks(): void
    {
        $this->checkPassportKeys();
        $this->checkOauthTables();
        $this->checkPersonalAccessClient();
        $this->checkAuthProvider();
    }

    private function addCheck(string $name, bool $pass, string $detail, ?string $fix = null): void
    {
        $this->checks[] = [
            'check' => $name,
            'status' => $pass ? 'PASS' : 'FAIL',
            'detail' => $detail,
            'fix' => $fix,
        ];
        if (! $pass) {
            $this->allPass = false;
        }
    }

    private function checkPassportKeys(): void
    {
        $privatePath = storage_path('oauth-private.key');
        $publicPath = storage_path('oauth-public.key');

        if (! file_exists($privatePath) || ! file_exists($publicPath)) {
            $this->addCheck(
                'Passport keys',
                false,
                'Missing Passport encryption keys',
                'php artisan passport:keys --force'
            );

            return;
        }

        $private = file_get_contents($privatePath);
        $public = file_get_contents($publicPath);

        if (! str_contains($private, 'PRIVATE KEY') || ! str_contains($public, 'PUBLIC KEY')) {
            $this->addCheck(
                'Passport keys',
                false,
                'Passport key files exist but appear invalid',
                'php artisan passport:keys --force'
            );

            return;
        }

        $this->addCheck('Passport keys', true, 'Keys present and valid');
    }

    private function checkOauthTables(): void
    {
        $required = ['oauth_clients', 'oauth_access_tokens', 'oauth_auth_codes', 'oauth_refresh_tokens'];
        $allExist = true;

        foreach ($required as $table) {
            if (! Schema::hasTable($table)) {
                $allExist = false;
                $this->addCheck("oauth_{$table}", false, "Table '{$table}' does not exist", 'php artisan migrate');
            }
        }

        if ($allExist) {
            $this->addCheck('OAuth tables', true, 'All required oauth tables exist');
        }
    }

    private function checkPersonalAccessClient(): void
    {
        $provider = $this->option('provider');

        if (! Schema::hasTable('oauth_clients')) {
            $this->addCheck('Personal access client', false, 'oauth_clients table does not exist', 'php artisan migrate');

            return;
        }

        // Auto-fix if requested before checking
        if ($this->option('fix-passport-client')) {
            $existing = DB::table('oauth_clients')
                ->where('revoked', false)
                ->where(function ($query) use ($provider) {
                    $query->where('provider', $provider)
                        ->orWhereNull('provider');
                })
                ->get()
                ->first(function ($client) {
                    $types = ! empty($client->grant_types) ? json_decode($client->grant_types, true) : [];

                    return is_array($types) && in_array('personal_access', $types);
                });

            if (! $existing) {
                $this->line('  → Creating missing personal access client...');
                $this->call('auth:ensure-passport-personal-client', ['--provider' => $provider]);
            }
        }

        try {
            $clients = DB::table('oauth_clients')
                ->where('revoked', false)
                ->where(function ($query) use ($provider) {
                    $query->where('provider', $provider)
                        ->orWhereNull('provider');
                })
                ->get();
        } catch (\Throwable $e) {
            $this->addCheck('Personal access client', false, 'Cannot query oauth_clients: '.$e->getMessage(), 'Check database connection');

            return;
        }

        $valid = null;
        foreach ($clients as $client) {
            $grantTypes = ! empty($client->grant_types) ? json_decode($client->grant_types, true) : [];
            if (is_array($grantTypes) && in_array('personal_access', $grantTypes)) {
                $valid = $client;
                break;
            }
        }

        if ($valid) {
            $this->addCheck(
                'Personal access client',
                true,
                "Client '{$valid->name}' (provider: {$valid->provider}) exists and has personal_access grant"
            );
        } else {
            $fix = "php artisan auth:ensure-passport-personal-client --provider={$provider}";
            $this->addCheck(
                'Personal access client',
                false,
                "No active personal access client found for provider '{$provider}'",
                $fix
            );
        }
    }

    private function checkAuthProvider(): void
    {
        $provider = $this->option('provider');
        $providers = config('auth.providers');
        $guards = config('auth.guards');

        if (! isset($providers[$provider])) {
            $this->addCheck('Auth provider', false, "Provider '{$provider}' is not defined in config/auth.php", 'Check config/auth.php');

            return;
        }

        $providerConfig = $providers[$provider];
        $model = $providerConfig['model'] ?? 'Not set';
        $passportGuard = collect($guards)->firstWhere('driver', 'passport');
        $guardProvider = $passportGuard['provider'] ?? 'unknown';

        if ($provider === $guardProvider) {
            $this->addCheck('Auth provider', true, "Provider '{$provider}' uses model {$model}, mapped by 'api' guard");
        } else {
            $this->addCheck('Auth provider', true, "Provider '{$provider}' uses model {$model} (not the api guard provider, but configured)");
        }
    }

    private function outputResults(): void
    {
        if ($this->option('json')) {
            $this->outputJson();

            return;
        }

        $this->newLine();
        $this->warn('  AUTH HEALTH CHECK');
        $this->newLine();

        foreach ($this->checks as $check) {
            $status = $check['status'] === 'PASS' ? '✅ PASS' : '❌ FAIL';
            $this->line("  {$status}  {$check['check']}");
            if ($check['status'] === 'FAIL') {
                $this->line("         {$check['detail']}");
            }
            if ($check['status'] === 'FAIL' && $check['fix']) {
                $this->line("         Fix: {$check['fix']}");
            }
        }

        $this->newLine();
        if ($this->allPass) {
            $this->info('  Result: PASS');
        } else {
            $this->error('  Result: FAIL');
            $this->line('  One or more checks failed. See above for details and fixes.');
        }
    }

    private function outputJson(): void
    {
        $data = [
            'result' => $this->allPass ? 'PASS' : 'FAIL',
            'checks' => $this->checks,
        ];

        echo json_encode($data, JSON_PRETTY_PRINT)."\n";
    }
}
