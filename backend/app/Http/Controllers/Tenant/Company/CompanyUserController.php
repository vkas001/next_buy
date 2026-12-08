<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\CompanyContextResolver;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Company-side employee accounts (the `users` table inside the company
 * database). The companyId is explicit — no implicit binding, which would
 * resolve against the wrong tier.
 */
class CompanyUserController extends Controller
{
    public function __construct(private readonly CompanyDatabaseManager $companyDatabaseManager) {}

    /**
     * List the company's employees (company-DB users) with their branch
     * assignments. Company context is activated for THIS company explicitly.
     */
    public function index(Request $request, int $companyId): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $company = Company::query()->find($companyId);
        if (! $company) {
            return response()->json([
                'success' => false,
                'message' => 'Company not found.',
            ], 404);
        }

        try {
            $this->companyDatabaseManager->setCompanyConnection($companyId, $tenant->id);
            config(['tenant.company_id' => $companyId]);

            $employees = CompanyUser::query()
                ->with(['branchAssignments.branch'])
                ->orderBy('name')
                ->get()
                ->map(fn (CompanyUser $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'username' => $employee->username,
                    'email' => $employee->email,
                    'is_active' => (bool) $employee->is_active,
                    'can_manage_all_branches' => (bool) $employee->can_manage_all_branches,
                    'branch_ids' => $employee->branchAssignments->pluck('branch_id')->map(fn ($id) => (int) $id)->all(),
                    'branches' => $employee->branchAssignments->map(fn ($a) => [
                        'id' => $a->branch_id,
                        'name' => $a->branch?->name,
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'data' => $employees,
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to list company users', [
                'tenant_id' => $tenant->id,
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load company users. Please try again.',
            ], 500);
        } finally {
            $this->clearCompanyContext();
        }
    }

    /**
     * Update a company employee (company-DB user): profile fields, status,
     * the all-branches bypass flag, and optional password.
     */
    public function update(Request $request, int $companyId, int $userId): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $company = Company::query()->find($companyId);
        if (! $company) {
            return response()->json([
                'success' => false,
                'message' => 'Company not found.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['boolean'],
            'can_manage_all_branches' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $this->companyDatabaseManager->setCompanyConnection($companyId, $tenant->id);
            config(['tenant.company_id' => $companyId]);

            /** @var CompanyUser|null $employee */
            $employee = CompanyUser::query()->find($userId);
            if (! $employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Company user not found.',
                ], 404);
            }

            $data = array_filter($validator->validated(), fn ($value) => $value !== null);

            // Email is unique inside the company database; validate manually
            // because exists/unique rules run on the default connection.
            if (array_key_exists('email', $data)) {
                $emailTaken = CompanyUser::query()
                    ->where('email', $data['email'])
                    ->whereKeyNot($employee->id)
                    ->exists();

                if ($emailTaken) {
                    return response()->json([
                        'success' => false,
                        'message' => 'A user with this email already exists in this company.',
                        'errors' => ['email' => ['Email already in use']],
                    ], 422);
                }
            }

            // Password: pass plaintext — the CompanyUser `hashed` cast hashes
            // exactly once (pre-hashing here would double-hash and corrupt it).
            if (($data['password'] ?? null) !== null) {
                $password = $data['password'];
                unset($data['password']);
                $employee->forceFill(['password' => $password])->save();
            }

            if ($data !== []) {
                $employee->update($data);
            }

            $employee->refresh();
            $employee->load(['branchAssignments.branch']);

            return response()->json([
                'success' => true,
                'message' => 'Company user updated',
                'data' => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'username' => $employee->username,
                    'email' => $employee->email,
                    'is_active' => (bool) $employee->is_active,
                    'can_manage_all_branches' => (bool) $employee->can_manage_all_branches,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to update company user', [
                'tenant_id' => $tenant->id,
                'company_id' => $companyId,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update the company user. Please try again.',
            ], 500);
        } finally {
            $this->clearCompanyContext();
        }
    }

    public function store(Request $request, int $companyId): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $company = Company::query()->find($companyId);
        if (! $company) {
            return response()->json([
                'success' => false,
                'message' => 'Company not found.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Driver-agnostic provisioning probe: ask information_schema
            // whether THIS company schema owns its users table. (Lazy MySQL
            // connects make hasTable() unreliable for nonexistent schemas.)
            $probeException = null;
            try {
                $this->companyDatabaseManager->setCompanyConnection($companyId, $tenant->id);
                $schemaName = config('database.connections.company.database');
                $provisioned = (bool) DB::connection('company')->selectOne(
                    'select count(*) as c from information_schema.tables where table_schema = ? and table_name = ?',
                    [$schemaName, 'users']
                )->c;
            } catch (Throwable $probeException) {
                $provisioned = false;
                report($probeException);
            }

            if (! $provisioned) {
                return response()->json([
                    'success' => false,
                    'message' => 'The company database is not provisioned yet.',
                ], 409);
            }

            config(['tenant.company_id' => $companyId]);

            // Uniqueness is scoped to THIS company's users table — validate
            // manually because exists-rules run on the default connection.
            $username = $request->input('username');
            $email = $request->filled('email')
                ? $request->input('email')
                : Str::slug($username).'@company.local';

            $taken = CompanyUser::query()
                ->where(function ($q) use ($username, $email) {
                    $q->where('username', $username)->orWhere('email', $email);
                })
                ->exists();

            if ($taken) {
                return response()->json([
                    'success' => false,
                    'message' => 'A user with this username or email already exists in this company.',
                    'errors' => ['username' => ['Username or email already in use']],
                ], 422);
            }

            $employee = CompanyUser::create([
                'name' => $request->input('name'),
                'username' => $username,
                'email' => $email,
                // Plaintext â€” the CompanyUser `hashed` cast hashes once.
                // Hash::make here would double-hash and corrupt the password.
                'password' => $request->input('password'),
                'is_active' => true,
            ]);

            AuditLogger::logEvent('tenant', 'company_user_created', null, (int) $employee->id, [], [
                'tenant_id' => $tenant->id,
                'company_id' => $companyId,
                'username' => $employee->username,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Company user created',
                'data' => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'username' => $employee->username,
                    'email' => $employee->email,
                    'company_id' => $companyId,
                ],
            ], 201);
        } catch (Throwable $e) {
            Log::error('Failed to create company user', [
                'tenant_id' => $tenant->id,
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the company user. Please try again.',
            ], 500);
        } finally {
            $this->clearCompanyContext();
        }
    }

    /**
     * Clear the company context activated by the employee endpoints so it does
     * not leak into the rest of the request.
     */
    private function clearCompanyContext(): void
    {
        try {
            app(CompanyContextResolver::class)->clear();
        } catch (Throwable) {
            // Context may never have been activated.
        }
    }
}
