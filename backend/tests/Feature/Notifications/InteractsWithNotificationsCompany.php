<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the notifications module + a sqlite company database for the
 * company-tier notification tests.
 */
trait InteractsWithNotificationsCompany
{
    protected AppModule $notificationsModule;

    protected function installNotificationsModule(): void
    {
        $this->notificationsModule = AppModule::create([
            'key' => 'notifications',
            'module_key' => 'notifications',
            'display_name' => 'Notifications',
            'component_name' => 'TenantNotifications',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/notifications/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->notificationsModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    /**
     * Grant the push/webhook/smtp setting permissions that are not yet part of
     * the central PermissionRegistry (they are reported for wiring separately).
     *
     * @param  array<int, string>  $extra
     */
    protected function grantNotificationChannelPermissions(array $extra = []): void
    {
        $permissions = array_merge([
            'notification_push_setting:view',
            'notification_push_setting:manage',
            'notification_webhook_setting:view',
            'notification_webhook_setting:manage',
            'notification_smtp_setting:view',
            'notification_smtp_setting:manage',
        ], $extra);

        $this->withinTenant(function () use ($permissions): void {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/notifications/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
