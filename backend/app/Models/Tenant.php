<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as ModelsTenant;

class Tenant extends ModelsTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'package_id',
            'package_expires_at',
            'is_active',
            'max_users',
            'max_companies',
            'max_storage_mb',
        ];
    }

    protected $fillable = [
        'id',
        'name',
        'package_id',
        'package_expires_at',
        'is_active',
        'max_users',
        'max_companies',
        'max_storage_mb',
        'data',
    ];

    protected $casts = [
        'package_expires_at' => 'datetime',
        'is_active' => 'boolean',
        'max_users' => 'integer',
        'max_companies' => 'integer',
        'max_storage_mb' => 'integer',
        'data' => 'array',
    ];

    /**
     * Get the package for this tenant
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * The modules installed for this tenant (via installed_app_modules).
     */
    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(AppModule::class, 'installed_app_modules')
            ->withPivot('status', 'version', 'installed_at')
            ->withTimestamps();
    }

    /**
     * Suspended tenants (`is_active = false`) are fully blocked — distinct
     * from an expired tenant, which is read-only (subscription-design §3.7).
     */
    public function isSuspended(): bool
    {
        return ! (bool) $this->is_active;
    }

    /**
     * Configured grace window (days) after `package_expires_at` during which
     * the tenant stays read-write.
     */
    public function gracePeriodDays(): int
    {
        return (int) config('packages.grace_period_days', 3);
    }

    /**
     * End of the grace window, or null for a lifetime (never-expiring) package.
     */
    public function graceEndsAt(): ?Carbon
    {
        return $this->package_expires_at?->copy()->addDays($this->gracePeriodDays());
    }

    /**
     * True once the grace window has elapsed (read-only). A null expiry is a
     * lifetime package and never expires.
     */
    public function isExpired(): bool
    {
        if ($this->package_expires_at === null) {
            return false;
        }

        return $this->package_expires_at->isPast()
            && now()->greaterThan($this->graceEndsAt());
    }

    /**
     * True while inside the post-expiry grace window (still read-write, but
     * the tenant is warned to renew).
     */
    public function inGrace(): bool
    {
        if ($this->package_expires_at === null) {
            return false;
        }

        return $this->package_expires_at->isPast()
            && ! now()->greaterThan($this->graceEndsAt());
    }

    /**
     * Expired tenants are read-only: reads/existing data pass, new writes block.
     */
    public function isReadOnly(): bool
    {
        return ! $this->isSuspended() && $this->isExpired();
    }

    /**
     * Active = not suspended and not past the grace window. Grace counts as
     * active (read-write) so existing behaviour is preserved during grace.
     */
    public function isPackageActive(): bool
    {
        return ! $this->isSuspended() && ! $this->isExpired();
    }

    /**
     * Check if tenant has access to a specific feature
     */
    public function hasFeature(string $featureCode): bool
    {
        if (! $this->isPackageActive()) {
            return false;
        }

        $package = $this->package;

        if (! $package) {
            return false;
        }

        return $package->hasFeature($featureCode);
    }

    /**
     * Get feature limit for tenant's package
     */
    public function getFeatureLimit(string $featureCode, ?string $limitKey = null)
    {
        $package = $this->package;

        if (! $package) {
            return null;
        }

        return $package->getFeatureLimit($featureCode, $limitKey);
    }

    /**
     * Check if tenant can add more users
     */
    public function canAddUser(): bool
    {
        if (! $this->isPackageActive()) {
            return false;
        }

        if ($this->max_users === -1) {
            return true;
        }

        try {
            $count = User::on('tenant')->count();

            return $count < $this->max_users;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Check if tenant can add more companies
     */
    public function canAddCompany(): bool
    {
        if (! $this->isPackageActive()) {
            return false;
        }

        if ($this->max_companies === -1 || $this->max_companies === null) {
            return true;
        }

        try {
            $count = Company::count();

            return $count < $this->max_companies;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Scope for active tenants
     */
    public function scopeActive($query)
    {
        $graceThreshold = now()->subDays((int) config('packages.grace_period_days', 3));

        return $query->where('is_active', true)
            ->where(function ($q) use ($graceThreshold) {
                $q->whereNull('package_expires_at')
                    ->orWhere('package_expires_at', '>', $graceThreshold);
            });
    }

    /**
     * Scope for expired tenants (past the grace window).
     */
    public function scopeExpired($query)
    {
        $graceThreshold = now()->subDays((int) config('packages.grace_period_days', 3));

        return $query->whereNotNull('package_expires_at')
            ->where('package_expires_at', '<=', $graceThreshold);
    }
}
