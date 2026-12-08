<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Services\WebsiteContentSanitizer;
use Tests\TestCase;

class WebsiteContentSanitizerTest extends TestCase
{
    private WebsiteContentSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sanitizer = new WebsiteContentSanitizer;
    }

    public function test_null_and_empty_input_are_preserved(): void
    {
        $this->assertNull($this->sanitizer->sanitize(null));
        $this->assertSame('', $this->sanitizer->sanitize('   '));
    }

    public function test_scripts_and_event_handlers_are_removed(): void
    {
        $output = (string) $this->sanitizer->sanitize(
            '<p onclick="evil()">Hello <strong>world</strong></p><script>alert(1)</script>'
        );

        $this->assertStringContainsString('<strong>world</strong>', $output);
        $this->assertStringNotContainsStringIgnoringCase('<script', $output);
        $this->assertStringNotContainsString('alert(1)', $output);
        $this->assertStringNotContainsString('onclick', $output);
    }

    public function test_dangerous_url_schemes_are_stripped(): void
    {
        $javascript = (string) $this->sanitizer->sanitize('<a href="javascript:alert(1)">x</a>');
        $data = (string) $this->sanitizer->sanitize('<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>');

        $this->assertStringNotContainsStringIgnoringCase('javascript:', $javascript);
        $this->assertStringNotContainsStringIgnoringCase('data:', $data);
        $this->assertStringContainsString('x', $javascript);
    }

    public function test_safe_links_and_formatting_are_kept_while_unknown_tags_are_unwrapped(): void
    {
        $output = (string) $this->sanitizer->sanitize(
            '<div><p>Keep <a href="https://example.com" title="ok">link</a></p></div>'
        );

        $this->assertStringContainsString('<p>', $output);
        $this->assertStringContainsString('href="https://example.com"', $output);
        $this->assertStringNotContainsString('<div', $output);
    }
}
