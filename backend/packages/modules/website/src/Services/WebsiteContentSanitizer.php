<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Server-side rich-text sanitizer with an explicit allowlist.
 *
 * Accepts a bounded subset of formatting HTML. Script/style-like elements are
 * dropped with their contents, every other unknown element is unwrapped
 * (children kept), comments are removed, and attributes are limited to a
 * per-tag allowlist. URL attributes are restricted to http(s), mailto, and
 * tel — javascript:, data:, and vbscript: are always stripped.
 */
class WebsiteContentSanitizer
{
    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED_TAGS = [
        'p' => [],
        'br' => [],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        's' => [],
        'ul' => [],
        'ol' => [],
        'li' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'blockquote' => [],
        'code' => [],
        'pre' => [],
        'hr' => [],
        'span' => [],
    ];

    /**
     * Elements that must be removed together with their contents.
     *
     * @var list<string>
     */
    private const DROPPED_WITH_CONTENTS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input',
        'button', 'textarea', 'select', 'noscript', 'template', 'svg', 'math',
    ];

    /**
     * @var list<string>
     */
    private const SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public function sanitize(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');

        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="website-sanitizer-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            return '';
        }

        $this->cleanChildren($root);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= (string) $dom->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Decide whether a URL attribute value may be kept.
     */
    public function isSafeUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '') {
            return false;
        }

        $lower = strtolower($url);

        foreach (['javascript:', 'data:', 'vbscript:'] as $unsafeScheme) {
            if (str_contains($lower, $unsafeScheme)) {
                return false;
            }
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        // No scheme → relative URL, allowed.
        if (! is_string($scheme) || $scheme === '') {
            return true;
        }

        return in_array(strtolower($scheme), self::SAFE_SCHEMES, true);
    }

    private function cleanChildren(DOMNode $node): void
    {
        $children = iterator_to_array($node->childNodes);

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);

                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROPPED_WITH_CONTENTS, true)) {
                $node->removeChild($child);

                continue;
            }

            if (! array_key_exists($tag, self::ALLOWED_TAGS)) {
                // Unwrap unknown tags: sanitize their children first, then
                // lift them into the parent so no unsupported markup survives.
                $this->cleanChildren($child);

                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }

                $node->removeChild($child);

                continue;
            }

            $this->cleanChildren($child);

            if ($child instanceof DOMElement) {
                $this->cleanAttributes($child, self::ALLOWED_TAGS[$tag]);
            }
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function cleanAttributes(DOMElement $element, array $allowed): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);

            if (! in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->nodeName);

                continue;
            }

            if (in_array($name, ['href', 'src'], true) && ! $this->isSafeUrl((string) $attribute->nodeValue)) {
                $element->removeAttribute($attribute->nodeName);
            }
        }
    }
}
