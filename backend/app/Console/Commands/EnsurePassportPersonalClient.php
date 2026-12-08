<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

class EnsurePassportPersonalClient extends Command
{
    protected $signature = 'auth:ensure-passport-personal-client
                            {--provider=users : The user provider name}
                            {--name=Infinity Biz Personal Access Client : The client name}';

    protected $description = 'Ensure a personal access client exists for Passport. Idempotent.';

    public function handle(): int
    {
        $provider = $this->option('provider');
        $clientName = $this->option('name');

        // Use DB query builder directly to avoid Passport model accessor conflict
        $table = (new Passport)->client()->getTable();
        $existing = DB::table($table)
            ->where('revoked', false)
            ->where(function ($query) use ($provider) {
                $query->where('provider', $provider)
                    ->orWhereNull('provider');
            })
            ->get()
            ->first(function ($client) {
                if (empty($client->grant_types)) {
                    return false;
                }
                $types = json_decode($client->grant_types, true);

                return is_array($types) && in_array('personal_access', $types);
            });

        if ($existing) {
            $this->info('Personal access client already exists:');
            $this->line("  ID:       {$existing->id}");
            $this->line("  Name:     {$existing->name}");
            $this->line("  Provider: {$existing->provider}");
            $this->line('  Revoked:  '.($existing->revoked ? 'Yes' : 'No'));

            return self::SUCCESS;
        }

        DB::table($table)->insert([
            'id' => (string) Str::orderedUuid(),
            'name' => $clientName,
            'secret' => Str::random(40),
            'provider' => $provider,
            'redirect_uris' => '[]',
            'grant_types' => json_encode(['personal_access']),
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->info("Personal access client created for provider '{$provider}'.");

        return self::SUCCESS;
    }
}
