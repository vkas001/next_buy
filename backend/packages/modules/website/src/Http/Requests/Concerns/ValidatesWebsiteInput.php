<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests\Concerns;

use Closure;

/**
 * Shared validation fragments for website management/contact Form Requests
 * (plan §9): normalized slugs, https-only URLs, and bounded SEO fields.
 */
trait ValidatesWebsiteInput
{
    /**
     * @return list<string>
     */
    protected function slugRules(bool $required = false): array
    {
        return array_merge(
            $required ? ['required'] : ['nullable'],
            ['string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        );
    }

    /**
     * Reject every non-https URL and any unsafe scheme (javascript:, data:,
     * vbscript:), including inside otherwise https-looking values.
     */
    protected function safeHttpsUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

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

    /**
     * @return array<string, mixed>
     */
    protected function seoRules(): array
    {
        // URL fields are NOT hard-rejected here: the WebsiteSeoNormalizer
        // sanitizes them on write (nulls anything non-https or with an unsafe
        // scheme), so a bad URL is dropped rather than failing the whole save.
        return [
            'seo' => ['nullable', 'array:title,description,canonical_url,robots,og,twitter,structured_data'],
            'seo.title' => ['nullable', 'string', 'max:200'],
            'seo.description' => ['nullable', 'string', 'max:400'],
            'seo.canonical_url' => ['nullable', 'string', 'max:255'],
            'seo.robots' => ['nullable', 'string', 'max:100'],
            'seo.og' => ['nullable', 'array:title,description,image_url'],
            'seo.og.title' => ['nullable', 'string', 'max:200'],
            'seo.og.description' => ['nullable', 'string', 'max:400'],
            'seo.og.image_url' => ['nullable', 'string', 'max:255'],
            'seo.twitter' => ['nullable', 'array:card,title,description,image_url'],
            'seo.twitter.card' => ['nullable', 'string', 'in:summary,summary_large_image'],
            'seo.twitter.title' => ['nullable', 'string', 'max:200'],
            'seo.twitter.description' => ['nullable', 'string', 'max:400'],
            'seo.twitter.image_url' => ['nullable', 'string', 'max:255'],
            'seo.structured_data' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function publicationRules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:draft,scheduled,published,archived'],
            'published_at' => ['nullable', 'date'],
            'unpublished_at' => ['nullable', 'date', 'after_or_equal:published_at'],
        ];
    }
}
