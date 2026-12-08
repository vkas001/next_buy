<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Reports\Services\ReportProviderRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Spatie\Browsershot\Browsershot;

/**
 * Renders a report to HTML (default) or PDF. The data comes from the same
 * provider the screen uses, so printed output can never drift from the UI.
 *
 * PDF uses Browsershot where a headless Chrome is available; when it is not,
 * the endpoint degrades to the HTML view rather than failing.
 */
class ReportRenderController extends Controller
{
    public function __construct(private readonly ReportProviderRegistry $registry) {}

    public function render(Request $request, string $key): Response
    {
        abort_unless($this->registry->has($key), 404);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'company_account_id' => ['nullable', 'integer'],
            'item_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'format' => ['nullable', 'in:html,pdf'],
        ]);

        $data = $this->registry->build($key, $validated);
        $html = $this->toHtml($key, $data);

        if (($validated['format'] ?? 'html') === 'pdf') {
            try {
                $pdf = Browsershot::html($html)->format('A4')->pdf();

                return response($pdf, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => "inline; filename=\"{$key}.pdf\"",
                ]);
            } catch (\Throwable $e) {
                report($e);
                // Fall through to HTML when no headless browser is available.
            }
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function toHtml(string $key, array $data): string
    {
        $title = str_replace('-', ' ', ucfirst($key));
        $rows = $this->rows($data);
        $totals = $data['totals'] ?? [];

        $thead = $rows === [] ? '' : '<tr>'.implode('', array_map(
            fn ($col) => '<th>'.e($col).'</th>',
            array_keys($rows[0]),
        )).'</tr>';

        $tbody = implode('', array_map(function (array $row): string {
            return '<tr>'.implode('', array_map(function ($value): string {
                $display = is_numeric($value) ? number_format((float) $value) : (string) ($value ?? '');

                return '<td>'.e($display).'</td>';
            }, $row)).'</tr>';
        }, $rows));

        $totalsHtml = $totals === [] ? '' : '<p class="totals">'.implode(' &nbsp;|&nbsp; ', array_map(
            fn ($k, $v) => e(str_replace('_', ' ', (string) $k)).': '.number_format((float) $v),
            array_keys($totals),
            array_values($totals),
        )).'</p>';

        return <<<HTML
        <!doctype html>
        <html><head><meta charset="utf-8"><title>{$title}</title>
        <style>
            body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; padding: 18px; }
            h1 { font-size: 18px; margin: 0 0 4px; }
            .meta { color: #555; margin-bottom: 12px; }
            table { width: 100%; border-collapse: collapse; margin-top: 8px; }
            th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; }
            th { background: #f3f3f3; }
            td:last-child, th:last-child { text-align: right; }
            .totals { margin-top: 10px; font-weight: bold; }
        </style></head>
        <body>
            <h1>{$title}</h1>
            <div class="meta">Generated {$this->now()}</div>
            <table><thead>{$thead}</thead><tbody>{$tbody}</tbody></table>
            {$totalsHtml}
        </body></html>
        HTML;
    }

    /**
     * Flatten a report payload into tabular rows for rendering.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $data): array
    {
        foreach (['rows', 'income', 'assets'] as $candidate) {
            if (isset($data[$candidate]) && is_array($data[$candidate]) && $data[$candidate] !== []) {
                return array_map(function ($row): array {
                    if (! is_array($row)) {
                        return ['value' => $row];
                    }

                    // Drop nested arrays (kept out of the flat print table).
                    return array_filter($row, fn ($v): bool => ! is_array($v));
                }, $data[$candidate]);
            }
        }

        return [];
    }

    private function now(): string
    {
        return now()->format('Y-m-d H:i');
    }
}
