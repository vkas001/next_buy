<?php

declare(strict_types=1);

namespace App\Services\Ird;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * PAN lookup against the IRD portal (https://ird.gov.np/pan-search/).
 *
 * The portal gates the lookup behind an invisible reCAPTCHA whose token is
 * bound to the ird.gov.np origin, so a plain HTTP client cannot satisfy it
 * (the API answers "Invalid Captcha Value."). We instead drive a real headless
 * browser through a Node + Playwright sidecar (tools/ird-pan-search.mjs) which
 * lets the in-page challenge run and relays the /api/getPanSearch/ response.
 *
 * The sidecar prints a single JSON object:
 *   { httpStatus: int, body: array|string }      on a completed lookup
 *   { error: string }                            on infrastructure failure
 */
class IrdPanService
{
    /**
     * Search a PAN on the IRD portal.
     *
     * @return array{success: bool, data?: array, error?: string}
     */
    public function search(string $pan): array
    {
        $pan = trim($pan);

        if (! preg_match('/^\d{9,10}$/', $pan)) {
            return ['success' => false, 'error' => 'Invalid PAN format. Must be 9-10 digits.'];
        }

        try {
            $output = $this->runSidecar($pan);
        } catch (ProcessTimedOutException) {
            return ['success' => false, 'error' => 'IRD lookup timed out. Please try again.'];
        } catch (Throwable $e) {
            Log::warning('IRD PAN search failed', ['pan' => $pan, 'error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'IRD lookup failed: '.$e->getMessage()];
        }

        $result = json_decode($output, true);

        if (! is_array($result)) {
            Log::warning('IRD PAN search returned unreadable output', ['pan' => $pan, 'output' => $output]);

            return ['success' => false, 'error' => 'IRD lookup returned an unexpected response.'];
        }

        if (isset($result['error'])) {
            return ['success' => false, 'error' => (string) $result['error']];
        }

        $body = $result['body'] ?? null;

        if (! is_array($body) || ($body['code'] ?? 0) !== 1) {
            $message = is_array($body) ? ($body['message'] ?? null) : null;

            return ['success' => false, 'error' => $message ?: 'PAN not found in IRD records'];
        }

        return ['success' => true, 'data' => $body['data'] ?? []];
    }

    /**
     * Run the Playwright sidecar and return its raw stdout.
     */
    protected function runSidecar(string $pan): string
    {
        $command = [
            (string) config('services.ird.node_binary', 'node'),
            (string) config('services.ird.script', base_path('tools/ird-pan-search.mjs')),
            $pan,
        ];

        if ((bool) config('services.ird.headful', false)) {
            $command[] = 'headful';
        }

        $process = new Process($command, base_path(), null, null, (float) config('services.ird.timeout', 60));
        $process->run();

        if (! $process->isSuccessful()) {
            $stderr = trim($process->getErrorOutput());

            throw new \RuntimeException($stderr !== '' ? $stderr : 'Sidecar exited with code '.$process->getExitCode());
        }

        return trim($process->getOutput());
    }
}
