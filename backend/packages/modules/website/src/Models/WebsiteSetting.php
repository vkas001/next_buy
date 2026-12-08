<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Company-tier website settings (one row per company database).
 *
 * CompanyScoped switches the connection to the active company database, so
 * there is no company_id column and no WHERE filtering — isolation is by
 * database.
 */
class WebsiteSetting extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'site_name',
        'site_tagline',
        'locale',
        'timezone',
        'contact_email',
        'contact_phone',
        'contact_address',
        'social_links',
        'analytics_settings',
        'robots_index',
        'robots_follow',
        'is_active',
    ];

    protected $casts = [
        'social_links' => 'array',
        'analytics_settings' => 'array',
        'robots_index' => 'boolean',
        'robots_follow' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Defaults returned when a company has not configured its website yet.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'site_name' => null,
            'site_tagline' => null,
            'locale' => 'en',
            'timezone' => 'Asia/Kathmandu',
            'contact_email' => null,
            'contact_phone' => null,
            'contact_address' => null,
            'social_links' => [],
            'analytics_settings' => [],
            'robots_index' => true,
            'robots_follow' => true,
            'is_active' => true,
        ];
    }
}
