<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfPushSetting;
use Ibiz\Modules\Notifications\Push\PushProviderRegistry;
use Ibiz\Modules\Notifications\Support\PushMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-company push provider settings. Credentials are write-only: they are
 * stored encrypted and never returned (R8).
 */
class PushSettingController extends Controller
{
    public function __construct(private readonly PushProviderRegistry $registry) {}

    public function show(): JsonResponse
    {
        $setting = NtfPushSetting::query()->where('is_active', true)->latest('id')->first();

        return response()->json([
            'success' => true,
            'data' => [
                'provider' => $setting?->provider,
                'is_active' => (bool) ($setting?->is_active ?? true),
                'has_credentials' => $setting !== null && ! empty($setting->credentials),
                'available_providers' => $this->registry->keys(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in($this->registry->keys())],
            'credentials' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $setting = NtfPushSetting::query()->updateOrCreate(
            ['id' => NtfPushSetting::query()->where('is_active', true)->latest('id')->value('id')],
            [
                'provider' => $validated['provider'],
                'credentials' => $validated['credentials'] ?? [],
                'is_active' => $validated['is_active'] ?? true,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Push settings saved',
            'data' => [
                'provider' => $setting->provider,
                'is_active' => (bool) $setting->is_active,
            ],
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
            'title' => ['nullable', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:500'],
        ]);

        $provider = $this->registry->resolve();
        $result = $provider->send(new PushMessage(
            token: $validated['device_token'],
            platform: $validated['platform'],
            title: $validated['title'] ?? 'iBIZ test push',
            body: $validated['body'] ?? null,
            data: ['type' => 'notification.test'],
        ));

        return response()->json([
            'success' => $result->ok,
            'data' => [
                'provider' => $result->provider,
                'message_id' => $result->messageId,
                'error' => $result->error,
            ],
        ], $result->ok ? 200 : 422);
    }
}
