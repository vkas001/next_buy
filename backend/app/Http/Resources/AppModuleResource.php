<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppModuleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'module_key' => $this->module_key,
            'display_name' => $this->display_name,
            'component_name' => $this->component_name,
            'managed_by' => $this->managed_by,
            'icon' => $this->icon,
            'realms' => $this->realms,
            'permission' => $this->permission,
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
            'bundle_url' => $this->resolveBundleUrl($this->bundle_url),
            'integrity' => $this->integrity,
            'version' => $this->version,
            'min_kernel_version' => $this->min_kernel_version,
            'min_app_version' => $this->min_app_version,
            'multi_instance' => $this->multi_instance,
            'required_features' => $this->required_features,
            'install_scope' => $this->install_scope,
            'sort_order' => $this->sort_order,
            'installed' => $this->when($this->relationLoaded('installs'), function () {
                $install = $this->installs->first();
                if (! $install) {
                    return null;
                }

                return [
                    'status' => $install->status,
                    'version' => $install->version,
                    'installed_at' => $install->installed_at?->toISOString(),
                ];
            }),
            'company_active' => $this->when(isset($this->companyActive), function () {
                return $this->companyActive;
            }),
            'category_assignments' => $this->whenLoaded('categoryAssignments', function () {
                return $this->categoryAssignments->map(fn ($row) => [
                    'category_key' => $row->category_key,
                    'default_in_category' => $row->default_in_category,
                ]);
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Module manifests store relative bundle paths; resolve them against the
     * configured CDN base (required via PACKAGES_CDN_URL, no fallback).
     */
    private function resolveBundleUrl(?string $bundleUrl): ?string
    {
        if (! $bundleUrl) {
            return null;
        }

        // Already absolute — return as-is
        if (str_starts_with($bundleUrl, 'http://') || str_starts_with($bundleUrl, 'https://')) {
            return $bundleUrl;
        }

        // Relative — prepend the configured CDN base (required, no fallback)
        return rtrim((string) config('packages.cdn_url'), '/').'/'.ltrim($bundleUrl, '/');
    }
}
