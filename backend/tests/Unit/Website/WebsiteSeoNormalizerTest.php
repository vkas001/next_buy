<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Services\WebsiteSeoNormalizer;
use Tests\TestCase;

/**
 * SEO normalization: bounded lengths, https-only URLs, allowlisted robots and
 * twitter cards, and schema-validated structured data.
 */
class WebsiteSeoNormalizerTest extends TestCase
{
    private WebsiteSeoNormalizer $seo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seo = new WebsiteSeoNormalizer;
    }

    public function test_it_normalizes_and_bounds_flat_fields(): void
    {
        $out = $this->seo->normalize([
            'title' => '  '.str_repeat('t', 200).'  ',
            'description' => "  A description\n",
            'canonical_url' => 'https://example.test/blog/post',
            'robots' => 'INDEX, follow, bogus, noindex',
            'og' => [
                'title' => 'OG title',
                'description' => 'OG description',
                'image_url' => 'https://cdn.example.test/og.jpg',
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => 'Twitter title',
                'image_url' => 'http://insecure.example.test/x.jpg',
            ],
        ]);

        $this->assertSame(WebsiteSeoNormalizer::MAX_TITLE, mb_strlen($out['title']));
        $this->assertSame('A description', $out['description']);
        $this->assertSame('https://example.test/blog/post', $out['canonical_url']);
        $this->assertSame('index,follow,noindex', $out['robots']);
        $this->assertSame('OG title', $out['og']['title']);
        $this->assertSame('https://cdn.example.test/og.jpg', $out['og']['image_url']);
        $this->assertSame('summary_large_image', $out['twitter']['card']);
        // http is not https -> dropped.
        $this->assertNull($out['twitter']['image_url']);
    }

    public function test_unsafe_and_non_https_urls_are_dropped(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', 'http://example.test/x', '/relative'] as $url) {
            $out = $this->seo->normalize(['canonical_url' => $url]);

            $this->assertNull($out['canonical_url'], "Expected [{$url}] to be rejected.");
        }
    }

    public function test_unknown_twitter_card_is_dropped(): void
    {
        $out = $this->seo->normalize(['twitter' => ['card' => 'gigantic']]);

        $this->assertNull($out['twitter']['card']);
    }

    public function test_structured_data_requires_schema_valid_context_and_type(): void
    {
        $valid = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => 'Hello',
            'author' => ['@type' => 'Person', 'name' => 'Jane'],
            'evil' => '<script>alert(1)</script>',
        ];

        $out = $this->seo->normalize(['structured_data' => $valid]);

        $this->assertSame('https://schema.org', $out['structured_data']['@context']);
        $this->assertSame('BlogPosting', $out['structured_data']['@type']);
        $this->assertSame('Hello', $out['structured_data']['headline']);
        $this->assertArrayNotHasKey('evil', $out['structured_data']);
    }

    public function test_structured_data_rejects_unknown_type_and_missing_context(): void
    {
        $this->assertNull($this->seo->normalize(['structured_data' => [
            '@context' => 'https://schema.org',
            '@type' => 'MaliciousThing',
        ]])['structured_data']);

        $this->assertNull($this->seo->normalize(['structured_data' => [
            '@type' => 'Article',
        ]])['structured_data']);

        $this->assertNull($this->seo->normalize(['structured_data' => 'not-an-array'])['structured_data']);
    }

    public function test_empty_and_invalid_input_returns_a_complete_null_shape(): void
    {
        $out = $this->seo->normalize(null);

        $this->assertSame([
            'title' => null,
            'description' => null,
            'canonical_url' => null,
            'robots' => null,
            'og' => ['title' => null, 'description' => null, 'image_url' => null],
            'twitter' => ['card' => null, 'title' => null, 'description' => null, 'image_url' => null],
            'structured_data' => null,
        ], $out);
    }
}
