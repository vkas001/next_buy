<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Jobs;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use Ibiz\Modules\PaymentGateway\Events\ModulePurchased;
use Ibiz\Modules\PaymentGateway\Models\AppModulePurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Installs a paid module for a tenant after payment capture.
 *
 * Runs `module:install` with --force-features to bypass the package gate —
 * the tenant paid for the module, so the subscription gate must not block it.
 */
class EnablePurchasedModule implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $purchaseId,
        public readonly string $tenantId,
        public readonly int $appModuleId,
    ) {}

    public function handle(): void
    {
        $purchase = AppModulePurchase::query()->find($this->purchaseId);

        if (! $purchase || $purchase->status !== 'pending') {
            Log::info('EnablePurchasedModule: purchase not in pending state — skipping.', [
                'purchase_id' => $this->purchaseId,
            ]);

            return;
        }

        $module = AppModule::query()->find($this->appModuleId);

        if (! $module) {
            Log::warning('EnablePurchasedModule: module not found — marking purchase failed.', [
                'app_module_id' => $this->appModuleId,
            ]);
            $purchase->update(['status' => 'failed']);

            return;
        }

        DB::transaction(function () use ($purchase, $module) {
            // Run module install for this single tenant, forcing features.
            $exitCode = Artisan::call('module:install', [
                'key' => $module->key,
                '--tenant' => [$this->tenantId],
                '--force-features' => true,
            ]);

            if ($exitCode !== 0) {
                throw new \RuntimeException('module:install failed with exit code '.$exitCode);
            }

            // Re-check the installed row to confirm it is enabled.
            $installed = InstalledAppModule::query()
                ->where('tenant_id', $this->tenantId)
                ->where('app_module_id', $this->appModuleId)
                ->where('status', 'enabled')
                ->exists();

            if (! $installed) {
                throw new \RuntimeException('Module install completed but installed_app_modules row is not enabled.');
            }

            $billingCycle = $purchase->billing_cycle;
            $expiresAt = match ($billingCycle) {
                'monthly' => now()->addMonth(),
                'yearly' => now()->addYear(),
                default => null, // one_time / lifetime
            };

            $purchase->update([
                'status' => 'active',
                'purchased_at' => now(),
                'expires_at' => $expiresAt,
            ]);
        });

        ModulePurchased::dispatch(
            $this->tenantId,
            $this->appModuleId,
            $this->purchaseId,
            $purchase->billing_cycle,
            $purchase->price,
        );
    }

    public function failed(\Throwable $e): void
    {
        Log::error('EnablePurchasedModule failed.', [
            'purchase_id' => $this->purchaseId,
            'tenant_id' => $this->tenantId,
            'app_module_id' => $this->appModuleId,
            'error' => $e->getMessage(),
        ]);

        AppModulePurchase::query()
            ->whereKey($this->purchaseId)
            ->update(['status' => 'failed']);
    }
}
