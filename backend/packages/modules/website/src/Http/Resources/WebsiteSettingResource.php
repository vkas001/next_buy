<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources;

use Ibiz\Modules\Website\Models\WebsiteSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated management shape for the company website settings.
 *
 * @mixin WebsiteSetting
 */
class WebsiteSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_name' => $this->site_name,
            'site_tagline' => $this->site_tagline,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'contact_address' => $this->contact_address,
            'social_links' => $this->social_links ?? [],
            'analytics_settings' => $this->analytics_settings ?? [],
            'robots_index' => (bool) $this->robots_index,
            'robots_follow' => (bool) $this->robots_follow,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
