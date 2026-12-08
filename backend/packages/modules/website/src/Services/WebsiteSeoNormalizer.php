<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Services;

/**
 * Bounded, normalized SEO metadata (plan §3.6 / §9).
 *
 * Every value is length-limited, URLs are restricted to https, robots tokens
 * and twitter cards come from fixed allowlists, and `structured_data` is only
 * kept after schema validation (@context + allowlisted @type) and recursive
 * key/size filtering — a client can never inject arbitrary JSON-LD.
 *
 * The same normalizer runs on write (persistence) and on public serialization,
 * so stored and returned SEO can never diverge.
 */
class WebsiteSeoNormalizer
{
    public const MAX_TITLE = 70;

    public const MAX_DESCRIPTION = 160;

    public const MAX_OG_TITLE = 95;

    public const MAX_OG_DESCRIPTION = 200;

    public const MAX_URL = 255;

    public const MAX_STRUCTURED_STRING = 500;

    public const MAX_STRUCTURED_ITEMS = 50;

    public const MAX_STRUCTURED_DEPTH = 3;

    /** @var list<string> */
    private const ROBOTS_TOKENS = ['index', 'noindex', 'follow', 'nofollow', 'noarchive', 'nosnippet'];

    /** @var list<string> */
    private const TWITTER_CARDS = ['summary', 'summary_large_image'];

    /** @var list<string> */
    private const STRUCTURED_TYPES = [
        'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'AboutPage', 'ContactPage',
        'Organization', 'LocalBusiness', 'Person', 'Product', 'Service', 'CreativeWork',
        'BreadcrumbList', 'ItemList', 'FAQPage', 'Question', 'Answer', 'Offer',
        'AggregateRating', 'PostalAddress',
    ];

    /**
     * @var list<string>
     */
    private const STRUCTURED_KEYS = [
        '@context', '@type', '@id', 'name', 'headline', 'description', 'url',
        'datePublished', 'dateModified', 'dateCreated', 'telephone', 'email',
        'price', 'priceCurrency', 'availability', 'ratingValue', 'reviewCount',
        'position', 'text', 'caption', 'contentUrl', 'embedUrl', 'logo', 'image',
        'sameAs', 'keywords', 'inLanguage', 'addressCountry', 'addressLocality',
        'addressRegion', 'postalCode', 'streetAddress',
        'author', 'publisher', 'address', 'offers', 'itemListElement', 'mainEntity',
        'item', 'aggregateRating', 'review', 'acceptedAnswer', 'suggestedAnswer',
        'brand',
    ];

    /**
     * @return array{
     *     title: ?string,
     *     description: ?string,
     *     canonical_url: ?string,
     *     robots: ?string,
     *     og: array{title: ?string, description: ?string, image_url: ?string},
     *     twitter: array{card: ?string, title: ?string, description: ?string, image_url: ?string},
     *     structured_data: ?array<string, mixed>
     * }
     */
    public function normalize(mixed $seo): array
    {
        $seo = is_array($seo) ? $seo : [];

        /** @var array<string, mixed> $og */
        $og = is_array($seo['og'] ?? null) ? $seo['og'] : [];
        /** @var array<string, mixed> $twitter */
        $twitter = is_array($seo['twitter'] ?? null) ? $seo['twitter'] : [];

        $card = $this->boundedString($twitter['card'] ?? null, 32);

        return [
            'title' => $this->boundedString($seo['title'] ?? null, self::MAX_TITLE),
            'description' => $this->boundedString($seo['description'] ?? null, self::MAX_DESCRIPTION),
            'canonical_url' => $this->httpsUrl($seo['canonical_url'] ?? null),
            'robots' => $this->robots($seo['robots'] ?? null),
            'og' => [
                'title' => $this->boundedString($og['title'] ?? null, self::MAX_OG_TITLE),
                'description' => $this->boundedString($og['description'] ?? null, self::MAX_OG_DESCRIPTION),
                'image_url' => $this->httpsUrl($og['image_url'] ?? null),
            ],
            'twitter' => [
                'card' => $card !== null && in_array($card, self::TWITTER_CARDS, true) ? $card : null,
                'title' => $this->boundedString($twitter['title'] ?? null, self::MAX_OG_TITLE),
                'description' => $this->boundedString($twitter['description'] ?? null, self::MAX_OG_DESCRIPTION),
                'image_url' => $this->httpsUrl($twitter['image_url'] ?? null),
            ],
            'structured_data' => $this->structuredData($seo['structured_data'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function structuredData(mixed $data): ?array
    {
        if (! is_array($data) || array_is_list($data)) {
            return null;
        }

        $context = $data['@context'] ?? null;
        $type = $data['@type'] ?? null;

        if (! is_string($context) || ! is_string($type)) {
            return null;
        }

        $context = strtolower(rtrim(trim($context), '/'));

        if ($context !== 'https://schema.org' && $context !== 'http://schema.org') {
            return null;
        }

        if (! in_array($type, self::STRUCTURED_TYPES, true)) {
            return null;
        }

        $filtered = $this->filterNode($data, 0);

        return $filtered === null ? null : ['@context' => 'https://schema.org'] + $filtered;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     */
    private function filterNode(array $node, int $depth): ?array
    {
        if ($depth > self::MAX_STRUCTURED_DEPTH) {
            return null;
        }

        $out = [];

        foreach ($node as $key => $value) {
            if (! is_string($key) || ! in_array($key, self::STRUCTURED_KEYS, true)) {
                continue;
            }

            $filtered = $this->filterValue($value, $depth);

            if ($filtered !== null) {
                $out[$key] = $filtered;
            }
        }

        return $out === [] ? null : $out;
    }

    private function filterValue(mixed $value, int $depth): mixed
    {
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : mb_substr($value, 0, self::MAX_STRUCTURED_STRING);
        }

        if (! is_array($value)) {
            return null;
        }

        if ($depth >= self::MAX_STRUCTURED_DEPTH) {
            return null;
        }

        if (array_is_list($value)) {
            $items = [];

            foreach (array_slice($value, 0, self::MAX_STRUCTURED_ITEMS) as $item) {
                $filtered = $this->filterValue($item, $depth + 1);

                if ($filtered !== null) {
                    $items[] = $filtered;
                }
            }

            return $items === [] ? null : $items;
        }

        return $this->filterNode($value, $depth + 1);
    }

    private function boundedString(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }

    private function httpsUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $url = trim($value);

        if ($url === '' || mb_strlen($url) > self::MAX_URL) {
            return null;
        }

        $lower = strtolower($url);

        foreach (['javascript:', 'data:', 'vbscript:'] as $unsafe) {
            if (str_contains($lower, $unsafe)) {
                return null;
            }
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (strtolower((string) $scheme) !== 'https' || ! is_string($host) || $host === '') {
            return null;
        }

        return $url;
    }

    private function robots(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $tokens = array_values(array_unique(array_filter(
            array_map(
                static fn (string $token): string => strtolower(trim($token)),
                explode(',', $value),
            ),
            static fn (string $token): bool => in_array($token, self::ROBOTS_TOKENS, true),
        )));

        return $tokens === [] ? null : implode(',', $tokens);
    }
}
