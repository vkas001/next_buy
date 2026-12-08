<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers;

use Ibiz\Modules\Integrations\Contracts\ProbesConnection;
use Ibiz\Modules\Integrations\Http\Requests\StoreIntegrationDeviceRequest;
use Ibiz\Modules\Integrations\Http\Requests\UpdateIntegrationDeviceRequest;
use Ibiz\Modules\Integrations\Http\Resources\IntegrationDeviceResource;
use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Services\CredentialVault;
use Ibiz\Modules\Integrations\Services\IntegrationProviderRegistry;
use Ibiz\Modules\Integrations\Services\IntegrationProviderResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class IntegrationDeviceController extends Controller
{
    public function __construct(
        private readonly CredentialVault $vault,
        private readonly IntegrationProviderRegistry $registry,
        private readonly IntegrationProviderResolver $resolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = IntegrationDevice::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('external_id', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($branchId = $request->input('branch_id')) {
            $query->where('branch_id', $branchId);
        }

        if ($definitionKey = $request->input('definition_key')) {
            $query->where('definition_key', $definitionKey);
        }

        $sortBy = in_array($request->input('sort_by'), ['name', 'created_at', 'last_seen_at', 'status'], true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $page = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => IntegrationDeviceResource::collection($page->items())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(int|string $device): JsonResponse
    {
        $model = $this->findDevice($device);

        return response()->json(['success' => true, 'data' => new IntegrationDeviceResource($model)]);
    }

    public function store(StoreIntegrationDeviceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $mode = $data['mode'] ?? 'push';

        $definition = $this->activeDefinition($data['definition_key']);
        $this->assertModeSupported($definition, $mode);

        $secret = $this->vault->generateDeviceSecret();

        $device = IntegrationDevice::create([
            'definition_key' => $data['definition_key'],
            'name' => $data['name'],
            'branch_id' => $data['branch_id'] ?? null,
            'external_id' => $data['external_id'],
            'serial_number' => $data['serial_number'] ?? null,
            'device_model_key' => $data['device_model_key'] ?? null,
            'mode' => $mode,
            'status' => $data['status'] ?? 'active',
            'timezone' => $data['timezone'] ?? null,
            'config' => $this->normalizeConfig($data['definition_key'], $data['config'] ?? null),
            'secret_encrypted' => $secret,
            'key_prefix' => $this->vault->keyPrefix($secret),
            'firmware' => $data['firmware'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Device registered. Store the secret now — it is shown once.',
            'data' => new IntegrationDeviceResource($device),
            'device_secret' => $secret,
        ], 201);
    }

    public function update(UpdateIntegrationDeviceRequest $request, int|string $device): JsonResponse
    {
        $model = $this->findDevice($device);
        $data = $request->validated();

        if (isset($data['mode'])) {
            $this->assertModeSupported($this->activeDefinition($model->definition_key), $data['mode']);
        }

        if (array_key_exists('config', $data)) {
            $data['config'] = $this->normalizeConfig($model->definition_key, $data['config']);
        }

        $model->fill($data)->save();

        return response()->json(['success' => true, 'data' => new IntegrationDeviceResource($model)]);
    }

    public function destroy(int|string $device): JsonResponse
    {
        $this->findDevice($device)->delete();

        return response()->json(['success' => true]);
    }

    public function rotateKey(int|string $device): JsonResponse
    {
        $model = $this->findDevice($device);
        $secret = $this->vault->generateDeviceSecret();

        // Clear any device-auth binding so the next handshake re-issues the key
        // (provider-specific; harmless for HMAC providers without the flag).
        $config = (array) ($model->config ?? []);
        unset($config['bound_at']);

        $model->forceFill([
            'secret_encrypted' => $secret,
            'key_prefix' => $this->vault->keyPrefix($secret),
            'config' => $config === [] ? null : $config,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Device secret rotated. Update the device now — shown once.',
            'device_secret' => $secret,
        ]);
    }

    public function testConnection(int|string $device): JsonResponse
    {
        $model = $this->findDevice($device);

        if (! $this->registry->has($model->definition_key)) {
            return response()->json(['success' => false, 'message' => 'No provider registered for this device type.'], 422);
        }

        $provider = $this->resolver->resolve($model->definition_key);

        if (! $provider instanceof ProbesConnection) {
            return response()->json(['success' => false, 'message' => 'This provider does not support connection testing.'], 422);
        }

        return response()->json(['success' => true, 'data' => $provider->probe($model)]);
    }

    private function findDevice(int|string $device): IntegrationDevice
    {
        return IntegrationDevice::query()->findOrFail((int) $device);
    }

    private function activeDefinition(string $key): IntegrationDefinition
    {
        $definition = IntegrationDefinition::query()->where('key', $key)->where('is_active', true)->first();

        if ($definition === null) {
            abort(422, "Unknown or inactive provider [{$key}].");
        }

        return $definition;
    }

    private function assertModeSupported(IntegrationDefinition $definition, string $mode): void
    {
        $capabilities = (array) ($definition->capabilities ?? []);

        $required = match ($mode) {
            'push' => ['push'],
            'pull' => ['pull'],
            'both' => ['push', 'pull'],
            default => [],
        };

        if (array_diff($required, $capabilities) !== []) {
            abort(422, "Provider [{$definition->key}] does not support the '{$mode}' mode.");
        }
    }

    /**
     * Let the provider normalize/validate its non-secret config (plan §3.4).
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>|null
     */
    private function normalizeConfig(string $definitionKey, ?array $config): ?array
    {
        if (! $this->registry->has($definitionKey)) {
            return $config;
        }

        $normalized = $this->registry->make($definitionKey)->validateConfig($config ?? []);

        return $normalized === [] ? null : $normalized;
    }
}
