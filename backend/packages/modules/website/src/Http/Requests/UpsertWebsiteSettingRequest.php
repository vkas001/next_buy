<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the company website settings singleton.
 *
 * Content-safety policy (plan §9): bounded lengths, https-only URLs, no
 * javascript:/data:/vbscript: schemes, and an explicit allowlist of analytics
 * keys. Secrets and arbitrary HTML/JavaScript settings are never accepted.
 */
class UpsertWebsiteSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('website_settings:edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'site_name' => ['nullable', 'string', 'max:150'],
            'site_tagline' => ['nullable', 'string', 'max:255'],
            'locale' => ['nullable', 'string', 'max:16', 'regex:/^[a-z]{2}([_-][A-Za-z]{2})?$/'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]+$/'],
            'contact_address' => ['nullable', 'string', 'max:500'],

            'social_links' => ['nullable', 'array:facebook,instagram,x,twitter,linkedin,youtube,tiktok,github'],
            'social_links.*' => ['nullable', 'string', 'max:500', $this->safeHttpsUrl()],

            'analytics_settings' => ['nullable', 'array:google_analytics_id,google_tag_manager_id,meta_pixel_id,plausible_domain'],
            'analytics_settings.google_analytics_id' => ['nullable', 'string', 'max:32', 'regex:/^G-[A-Za-z0-9]+$/'],
            'analytics_settings.google_tag_manager_id' => ['nullable', 'string', 'max:32', 'regex:/^GTM-[A-Za-z0-9]+$/'],
            'analytics_settings.meta_pixel_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+$/'],
            'analytics_settings.plausible_domain' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],

            'robots_index' => ['sometimes', 'boolean'],
            'robots_follow' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Reject every non-https URL and any unsafe scheme (javascript:, data:,
     * vbscript:), including inside otherwise https-looking values.
     */
    protected function safeHttpsUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $url = trim((string) $value);
            $lower = strtolower($url);

            if (str_contains($lower, 'javascript:')
                || str_contains($lower, 'data:')
                || str_contains($lower, 'vbscript:')) {
                $fail("The {$attribute} must not use an unsafe URL scheme.");

                return;
            }

            $scheme = parse_url($url, PHP_URL_SCHEME);
            $host = parse_url($url, PHP_URL_HOST);

            if (strtolower((string) $scheme) !== 'https' || ! is_string($host) || $host === '') {
                $fail("The {$attribute} must be a valid https URL.");
            }
        };
    }
}
