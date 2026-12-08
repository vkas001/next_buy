<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Masters\Support\DocumentTemplateSampleData;
use Ibiz\Modules\Masters\Support\NumberToWordsNpr;

/**
 * The single document rendering engine (design v2-document-design Part B.1).
 *
 * Templates are admin-editable HTML snippets with curly-brace placeholders.
 * The engine resolves placeholders against a data array and wraps the
 * resolved header/body/footer in one self-contained HTML document whose
 * `@page`/font/colour rules come from the template config.
 *
 * Supported placeholder syntax:
 *   {{ path.to.value }}          dot access, HTML-escaped
 *   {{ fmt path.to.value }}      integer minor units → NPR lakh/crore string
 *   {{#each items}} … {{/each}}  repeat the block per array element
 *   {{ field }} / {{ @index }}   resolve against the current loop element
 *
 * Unknown placeholders (and array/object values) render as an empty string.
 * Every substituted value is escaped with htmlspecialchars so template data
 * can never inject markup (design Part B.3 / Part E.3).
 */
class DocumentRenderService
{
    /**
     * Render a saved template into one full HTML document.
     *
     * When `$data` is empty the sample dataset is used (by `$sample`, falling
     * back to the default) so the template can be rendered standalone.
     *
     * @param  array<string, mixed>  $data
     */
    public function renderHtml(DocumentTemplate $template, array $data, ?string $sample = null): string
    {
        if ($data === []) {
            $data = $this->sampleData($sample ?? DocumentTemplateSampleData::DEFAULT_KEY);
        }

        return $this->renderParts(
            (string) ($template->header_template ?? ''),
            (string) ($template->body_template ?? ''),
            (string) ($template->footer_template ?? ''),
            $this->normalizeConfig($template->config),
            $data,
        );
    }

    /**
     * Render unsaved editor content (used by the preview endpoint).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     */
    public function renderParts(string $header, string $body, string $footer, array $config, array $data): string
    {
        return $this->wrapDocument(
            $this->render($header, $data),
            $this->render($body, $data),
            $this->render($footer, $data),
            $config,
        );
    }

    /**
     * Render one template snippet (header, body or footer) in isolation.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $template, array $data): string
    {
        return $this->renderBlock($template, [$data]);
    }

    /**
     * @return list<string>
     */
    public function sampleDatasets(): array
    {
        return DocumentTemplateSampleData::keys();
    }

    /**
     * @return array<string, mixed>
     */
    public function sampleData(string $key): array
    {
        return DocumentTemplateSampleData::for($key);
    }

    /**
     * @return list<array{label: string, placeholders: list<array{key: string, label: string}>}>
     */
    public function placeholderGroups(): array
    {
        return DocumentTemplateSampleData::placeholderGroups();
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeConfig(mixed $config): array
    {
        if (is_string($config)) {
            $decoded = json_decode($config, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($config) ? $config : [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function wrapDocument(string $header, string $body, string $footer, array $config): string
    {
        $layout = is_array($config['layout'] ?? null) ? $config['layout'] : [];
        $font = is_array($config['font'] ?? null) ? $config['font'] : [];
        $colors = is_array($config['colors'] ?? null) ? $config['colors'] : [];

        $paperSize = (string) ($layout['paper_size'] ?? 'A4');
        $orientation = (string) ($layout['orientation'] ?? 'portrait');
        $margins = is_array($layout['margins'] ?? null) ? $layout['margins'] : [];

        $fontFamily = (string) ($font['family'] ?? 'Arial, Helvetica, sans-serif');
        $fontSize = $this->normalizeFontSize($font['size'] ?? '12px');
        $primary = $this->sanitizeColor($colors['primary'] ?? '#1f4e79', '#1f4e79');
        $accent = $this->sanitizeColor($colors['accent'] ?? '#475467', '#475467');

        $marginCss = $this->marginCss($margins);
        $pageSize = $this->pageSizeCss($paperSize, $orientation);

        $styles = implode("\n", [
            '@page { size: '.$pageSize.'; margin: '.$marginCss.'; }',
            ':root { --doc-primary: '.$primary.'; --doc-accent: '.$accent.'; }',
            '* { box-sizing: border-box; }',
            'html, body { margin: 0; padding: 0; }',
            'body { font-family: '.$fontFamily.'; font-size: '.$fontSize.'; color: #1f2937; padding: '.$marginCss.'; }',
            'table { border-collapse: collapse; width: 100%; }',
            'th, td { padding: 4px 6px; vertical-align: top; }',
            '.text-right { text-align: right; }',
            '.totals td { border-bottom: 1px solid #e5e7eb; }',
            '.grand-total td { font-weight: 700; border-top: 2px solid var(--doc-primary); border-bottom: none; }',
            '.header { text-align: center; border-bottom: 1px solid #e5e7eb; padding-bottom: 8px; margin-bottom: 12px; }',
            '.signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 32px; }',
            '.signatures .sig { flex: 1; text-align: center; }',
            '.footer { margin-top: 16px; font-size: 0.85em; color: var(--doc-accent); text-align: center; }',
        ]);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Document</title>
<style>
{$styles}
</style>
</head>
<body>
<header class="doc-header">{$header}</header>
<main class="doc-body">{$body}</main>
<footer class="doc-footer">{$footer}</footer>
</body>
</html>
HTML;
    }

    /**
     * Resolve a placeholder block against a stack of scopes (root first, the
     * current loop element last). Innermost scope wins.
     *
     * @param  list<array<string, mixed>>  $scopes
     */
    private function renderBlock(string $template, array $scopes): string
    {
        $output = '';
        $offset = 0;
        $length = strlen($template);

        while ($offset < $length) {
            $open = strpos($template, '{{', $offset);

            if ($open === false) {
                $output .= substr($template, $offset);
                break;
            }

            $output .= substr($template, $offset, $open - $offset);

            $close = strpos($template, '}}', $open + 2);

            if ($close === false) {
                $output .= substr($template, $open);
                break;
            }

            $expression = trim(substr($template, $open + 2, $close - $open - 2));
            $offset = $close + 2;

            if (str_starts_with($expression, '#each')) {
                $path = trim(substr($expression, 5));
                [$body, $offset] = $this->extractEachBody($template, $offset);
                $output .= $this->renderLoop($body, $path, $scopes);

                continue;
            }

            if ($expression === '/each') {
                continue;
            }

            $output .= $this->escape($this->renderExpression($expression, $scopes));
        }

        return $output;
    }

    /**
     * Return the inner block of the `{{#each}}` that starts at `$offset`, plus
     * the offset just past its matching `{{/each}}` (nesting-aware).
     *
     * @return array{0: string, 1: int}
     */
    private function extractEachBody(string $template, int $offset): array
    {
        $bodyStart = $offset;
        $cursor = $offset;
        $depth = 1;
        $length = strlen($template);

        while ($cursor < $length) {
            $open = strpos($template, '{{', $cursor);

            if ($open === false) {
                break;
            }

            $close = strpos($template, '}}', $open + 2);

            if ($close === false) {
                break;
            }

            $expression = trim(substr($template, $open + 2, $close - $open - 2));

            if (str_starts_with($expression, '#each')) {
                $depth++;
            } elseif ($expression === '/each') {
                $depth--;

                if ($depth === 0) {
                    return [substr($template, $bodyStart, $open - $bodyStart), $close + 2];
                }
            }

            $cursor = $close + 2;
        }

        return [substr($template, $bodyStart), $length];
    }

    /**
     * @param  list<array<string, mixed>>  $scopes
     */
    private function renderLoop(string $body, string $path, array $scopes): string
    {
        [$found, $collection] = $this->resolve($path, $scopes);

        if (! $found || ! is_array($collection)) {
            return '';
        }

        $output = '';
        $index = 0;
        $last = count($collection) - 1;

        foreach ($collection as $item) {
            $itemScopes = $scopes;
            $itemScopes[] = is_array($item) ? $item : ['value' => $item];
            $itemScopes[] = [
                '@index' => $index,
                '@number' => $index + 1,
                '@first' => $index === 0,
                '@last' => $index === $last,
            ];

            $output .= $this->renderBlock($body, $itemScopes);
            $index++;
        }

        return $output;
    }

    /**
     * @param  list<array<string, mixed>>  $scopes
     */
    private function renderExpression(string $expression, array $scopes): string
    {
        $expression = trim($expression);

        if ($expression === '') {
            return '';
        }

        $format = false;

        if (str_starts_with($expression, 'fmt ')) {
            $format = true;
            $expression = trim(substr($expression, 4));
        }

        [$found, $value] = $this->resolve($expression, $scopes);

        if (! $found || $value === null || is_array($value)) {
            return '';
        }

        if (is_bool($value)) {
            $value = $value ? '1' : '';
        }

        if ($format) {
            return is_numeric($value) ? NumberToWordsNpr::formatMinor((int) $value) : '';
        }

        return (string) $value;
    }

    /**
     * Resolve a dotted (or `@`-scoped) path across the scope stack.
     *
     * @param  list<array<string, mixed>>  $scopes
     * @return array{0: bool, 1: mixed}
     */
    private function resolve(string $path, array $scopes): array
    {
        $path = trim($path);

        if ($path === '') {
            return [false, null];
        }

        if (str_starts_with($path, '@')) {
            for ($index = count($scopes) - 1; $index >= 0; $index--) {
                if (array_key_exists($path, $scopes[$index])) {
                    return [true, $scopes[$index][$path]];
                }
            }

            return [false, null];
        }

        $segments = explode('.', $path);

        for ($index = count($scopes) - 1; $index >= 0; $index--) {
            $result = $this->resolveWithin($scopes[$index], $segments);

            if ($result[0]) {
                return $result;
            }
        }

        return [false, null];
    }

    /**
     * @param  array<string, mixed>  $scope
     * @param  list<string>  $segments
     * @return array{0: bool, 1: mixed}
     */
    private function resolveWithin(array $scope, array $segments): array
    {
        $current = $scope;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return [false, null];
            }

            $current = $current[$segment];
        }

        return [true, $current];
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $margins
     */
    private function marginCss(array $margins): string
    {
        $default = 12.0;
        $top = $this->millimetres($margins['top'] ?? $default, $default);
        $right = $this->millimetres($margins['right'] ?? $default, $default);
        $bottom = $this->millimetres($margins['bottom'] ?? $default, $default);
        $left = $this->millimetres($margins['left'] ?? $default, $default);

        return $top.'mm '.$right.'mm '.$bottom.'mm '.$left.'mm';
    }

    private function millimetres(mixed $value, float $default): float
    {
        return is_numeric($value) ? max(0.0, (float) $value) : $default;
    }

    private function pageSizeCss(string $paperSize, string $orientation): string
    {
        $paperSize = trim($paperSize);
        $orientation = in_array($orientation, ['portrait', 'landscape'], true) ? $orientation : 'portrait';

        if (preg_match('/^\d+(\.\d+)?mm$/i', $paperSize) === 1) {
            return strtolower($paperSize).' auto';
        }

        if (preg_match('/^[A-Za-z0-9]+$/', $paperSize) !== 1) {
            $paperSize = 'A4';
        }

        return $paperSize.' '.$orientation;
    }

    private function normalizeFontSize(mixed $size): string
    {
        if (is_numeric($size)) {
            return max(1.0, (float) $size).'px';
        }

        if (is_string($size) && preg_match('/^\d+(\.\d+)?(px|pt|mm|em|rem|%)$/', $size) === 1) {
            return $size;
        }

        return '12px';
    }

    private function sanitizeColor(mixed $color, string $fallback): string
    {
        if (! is_string($color)) {
            return $fallback;
        }

        $color = trim($color);

        if (preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $color) === 1) {
            return $color;
        }

        if (preg_match('/^rgba?\([\d\s.,%]+\)$/i', $color) === 1) {
            return $color;
        }

        if (preg_match('/^[a-zA-Z]+$/', $color) === 1) {
            return $color;
        }

        return $fallback;
    }
}
