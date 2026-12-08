<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Models\WebsiteSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public shape for website settings. Exposes only frontend fields — never the
 * internal id, audit columns, or any unpublished/management-only state.
 *
 * @mixin WebsiteSetting
 */
class PublicWebsiteSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $socialLinks = collect($this->social_links ?? [])
            ->map(fn (mixed $url): ?string => is_string($url) ? trim($url) : null)
            ->filter(fn (?string $url): bool => $url !== null && str_starts_with(strtolower($url), 'https://'))
            ->all();

        return [
            'site_name' => $this->site_name,
            'site_tagline' => $this->site_tagline,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'contact_address' => $this->contact_address,
            'social_links' => (object) $socialLinks,
            'robots_index' => (bool) $this->robots_index,
            'robots_follow' => (bool) $this->robots_follow,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
