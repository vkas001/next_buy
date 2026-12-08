<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Cross-module API gateway (Plan 8.5).
 *
 * Lets one module read/write another module's data synchronously without
 * knowing its internal routes: it builds `/api/company/{moduleKey}/{path}`
 * and dispatches through the Router, which runs the route's middleware
 * stack — `auth:api`, `resolve.tenant.scope`, `module.enabled:{key}` — the
 * same pipeline a real HTTP call would traverse.
 *
 * The caller's auth + tenancy context (Authorization bearer token,
 * X-Tenant-ID, X-Company-ID, X-Branch-ID, X-Fiscal-Year-ID) is carried onto
 * the sub-request so the target endpoint resolves the same tenant/company.
 * Router::dispatch does not swap the container's `request` binding or run
 * global middleware, so the outer request is untouched.
 */
class ModuleApi
{
    /**
     * Headers that define the tenant/company/auth context of a request.
     */
    private const CONTEXT_HEADERS = [
        'Authorization',
        'X-Tenant-ID',
        'X-Company-ID',
        'X-Branch-ID',
        'X-Fiscal-Year-ID',
    ];

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public static function get(string $moduleKey, string $path, array $params = [], array $headers = []): array
    {
        return static::request('GET', $moduleKey, $path, $params, $headers);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public static function post(string $moduleKey, string $path, array $params = [], array $headers = []): array
    {
        return static::request('POST', $moduleKey, $path, $params, $headers);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public static function put(string $moduleKey, string $path, array $params = [], array $headers = []): array
    {
        return static::request('PUT', $moduleKey, $path, $params, $headers);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public static function delete(string $moduleKey, string $path, array $params = [], array $headers = []): array
    {
        return static::request('DELETE', $moduleKey, $path, $params, $headers);
    }

    /**
     * Dispatch an in-process sub-request to a module endpoint.
     *
     * @param  string  $method  HTTP verb (GET/POST/PUT/DELETE)
     * @param  array<string, mixed>  $params  Query (GET/DELETE) or JSON body (POST/PUT)
     * @param  array<string, string>  $headers  Extra headers merged over the calling context
     * @return array<string, mixed> Decoded JSON payload
     *
     * @throws ModuleApiException On non-2xx response or missing route
     */
    protected static function request(string $method, string $moduleKey, string $path, array $params, array $headers): array
    {
        $url = '/api/company/'.$moduleKey.'/'.ltrim($path, '/');

        $request = Request::create($url, strtoupper($method), $params);

        static::carryContext($request, $headers);

        // POST/PUT bodies are JSON, not form-encoded.
        if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            $request->headers->set('Content-Type', 'application/json');
            $request->json()->replace($params);
        }

        try {
            // Router::dispatch does NOT swap the container's `request` binding
            // (the HTTP Kernel does that before invoking the router). Route
            // closures/controllers resolve Request from the container, so we
            // bind the synthetic request ourselves and restore afterwards —
            // otherwise the target endpoint would read the OUTER request's
            // headers/body instead of the sub-request's.
            $previousRequest = app()->has('request') ? app('request') : null;
            app()->instance('request', $request);

            $response = app(Router::class)->dispatch($request);
        } catch (HttpExceptionInterface $e) {
            throw new ModuleApiException(
                "Module API '{$moduleKey}/{$path}' failed: ".$e->getMessage(),
                $e->getStatusCode(),
            );
        } finally {
            if (isset($previousRequest)) {
                app()->instance('request', $previousRequest);
            }
        }

        return static::decode($response, $moduleKey, $path);
    }

    /**
     * Copy the calling request's context headers, then apply explicit overrides.
     *
     * @param  array<string, string>  $overrides
     */
    protected static function carryContext(Request $request, array $overrides): void
    {
        $current = request();

        foreach (self::CONTEXT_HEADERS as $header) {
            if ($current !== null && $current->headers->has($header)) {
                $request->headers->set($header, $current->headers->get($header));
            }
        }

        foreach ($overrides as $header => $value) {
            $request->headers->set($header, $value);
        }
    }

    /**
     * Decode the sub-request response into a payload array.
     *
     * @return array<string, mixed>
     *
     * @throws ModuleApiException When the endpoint returns a non-2xx status
     */
    protected static function decode(Response $response, string $moduleKey, string $path): array
    {
        $status = $response->getStatusCode();

        $decoded = json_decode((string) $response->getContent(), true);
        $payload = is_array($decoded) ? $decoded : ['raw' => (string) $response->getContent()];

        if ($status >= 400) {
            throw new ModuleApiException(
                "Module API '{$moduleKey}/{$path}' responded with HTTP {$status}.",
                $status,
                $payload,
            );
        }

        return $payload;
    }
}
