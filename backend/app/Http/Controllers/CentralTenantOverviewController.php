<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CentralTenantOverviewController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if (! $user || ! $user->hasAnyRole(['Central Super Admin', 'Central Admin'])) {
            return response()->json([
                'error' => 'Forbidden',
                'message' => 'Only central administrators can access tenant-wide overview data.',
            ], 403);
        }

        $tenantsQuery = Tenant::query()->with('domains')->orderBy('id');
        if ($request->filled('tenant_id')) {
            $tenantsQuery->where('id', $request->tenant_id);
        }

        $tenants = $tenantsQuery->get();
        $overview = [];

        foreach ($tenants as $tenant) {
            $databaseName = $this->resolveDatabaseName($tenant);

            try {
                tenancy()->initialize($tenant);

                $overview[] = [
                    'tenant_id' => $tenant->id,
                    'name' => $tenant->name ?? null,
                    'is_active' => (bool) ($tenant->is_active ?? false),
                    'domains' => $tenant->domains->pluck('domain')->values()->all(),
                    'database' => $databaseName,
                    'stats' => [
                        'companies' => $this->countTable('companies'),
                        'branches' => $this->countTable('branches'),
                        'users' => $this->countTable('users'),
                        'fiscal_years' => $this->countTable('fiscal_years'),
                        'accounts' => $this->countTable('accounts'),
                        'items' => $this->countTable('items'),
                        'vouchers' => $this->countTable('vouchers'),
                        'invoices' => $this->countTable('invoices'),
                        'audit_logs' => $this->countTable('audit_logs'),
                    ],
                ];
            } catch (Throwable $e) {
                $overview[] = [
                    'tenant_id' => $tenant->id,
                    'name' => $tenant->name ?? null,
                    'is_active' => (bool) ($tenant->is_active ?? false),
                    'domains' => $tenant->domains->pluck('domain')->values()->all(),
                    'database' => $databaseName,
                    'error' => $e->getMessage(),
                ];
            } finally {
                if (tenancy()->initialized) {
                    tenancy()->end();
                }
            }
        }

        return response()->json([
            'total_tenants' => $tenants->count(),
            'tenants' => $overview,
        ]);
    }

    protected function countTable(string $table): ?int
    {
        if (! Schema::hasTable($table)) {
            return null;
        }

        return DB::table($table)->count();
    }

    protected function resolveDatabaseName(Tenant $tenant): ?string
    {
        try {
            return $tenant->database()->getName();
        } catch (Throwable) {
            return null;
        }
    }
}
