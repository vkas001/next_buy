<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppModule extends Model
{
    use HasFactory;

    /**
     * The central connection from tenancy config — resolves to the shared
     * central DB (mysql/mariadb in production, sqlite in tests).
     */
    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'key',
        'module_key',
        'display_name',
        'component_name',
        'managed_by',
        'icon',
        'realms',
        'permission',
        'is_system',
        'is_active',
        'bundle_url',
        'integrity',
        'version',
        'min_kernel_version',
        'min_app_version',
        'required_features',
        'requires',
        'suggests',
        'install_scope',
        'multi_instance',
        'table_prefixes',
        'sort_order',
    ];

    protected $casts = [
        'realms' => 'array',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'multi_instance' => 'boolean',
        'required_features' => 'array',
        'requires' => 'array',
        'suggests' => 'array',
        'table_prefixes' => 'array',
    ];

    /**
     * The tenants that have this module installed.
     */
    public function installedTenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'installed_app_modules')
            ->withPivot('status', 'version', 'installed_at')
            ->withTimestamps();
    }

    /**
     * Per-tenant install rows for this module.
     */
    public function installs(): HasMany
    {
        return $this->hasMany(InstalledAppModule::class);
    }

    /**
     * Industry-category availability rows (central module_categories pivot).
     */
    public function categoryAssignments(): HasMany
    {
        return $this->hasMany(ModuleCategory::class, 'app_module_id');
    }

    /**
     * The category keys this module is restricted to. When this returns null,
     * the module is universal (no category restrictions).
     *
     * @return array<string>|null
     */
    public function restrictedCategoryKeys(): ?array
    {
        $keys = $this->categoryAssignments->pluck('category_key');

        return $keys->isEmpty() ? null : $keys->all();
    }

    /**
     * Scope: built-in system apps only.
     */
    public function scopeSystem($query)
    {
        return $query->where('is_system', true);
    }

    /**
     * Scope: active modules only.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: launcher windows only (rows with a component). Headless module
     * rows (component_name NULL) are feature-gating metadata, never UI entries.
     */
    public function scopeWindows($query)
    {
        return $query->whereNotNull('component_name');
    }

    /**
     * Scope: ordered by sort_order.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('display_name');
    }

    /**
     * System modules cannot be uninstalled (they are always available per
     * tenant). The `module:uninstall` command checks this guard.
     */
    public function canBeUninstalled(): bool
    {
        return ! $this->is_system;
    }

    /**
     * Required module keys that are not installed/enabled for a tenant. Empty
     * when every `requires` entry is satisfied (or none are declared). Used by
     * the manifest to surface a "requires X" badge — never to block routes.
     *
     * @return array<int, string>
     */
    public function missingRequires(?string $tenantId = null): array
    {
        $required = $this->requires ?? [];

        if (empty($required)) {
            return [];
        }

        $tenantId ??= tenant()?->id;

        if ($tenantId === null) {
            return array_values($required);
        }

        $installedKeys = self::query()
            ->whereIn('key', $required)
            ->whereHas('installs', fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->where('status', 'enabled'))
            ->pluck('key')
            ->all();

        return array_values(array_diff($required, $installedKeys));
    }
}
