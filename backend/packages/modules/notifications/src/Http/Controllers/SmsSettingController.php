<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfSmsSetting;
use Ibiz\Modules\Notifications\Services\SmsProviderRegistry;
use Ibiz\Modules\Notifications\Support\SmsMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-company SMS provider settings. Credentials are write-only: they are
 * stored encrypted and never returned (R8).
 */
class SmsSettingController extends Controller
{
    public function __construct(private readonly SmsProviderRegistry $registry) {}

    public function show(): JsonResponse
    {
        $setting = NtfSmsSetting::query()->where('is_active', true)->latest('id')->first();

        return response()->json([
            'success' => true,
            'data' => [
                'provider' => $setting?->provider,
                'sender_id' => $setting?->sender_id,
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
            'sender_id' => ['nullable', 'string', 'max:40'],
            'credentials' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $setting = NtfSmsSetting::query()->updateOrCreate(
            ['id' => NtfSmsSetting::query()->where('is_active', true)->latest('id')->value('id')],
            [
                'provider' => $validated['provider'],
                'sender_id' => $validated['sender_id'] ?? null,
                'credentials' => $validated['credentials'] ?? [],
                'is_active' => $validated['is_active'] ?? true,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'SMS settings saved',
            'data' => [
                'provider' => $setting->provider,
                'sender_id' => $setting->sender_id,
                'is_active' => (bool) $setting->is_active,
            ],
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to' => ['required', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:320'],
        ]);

        $provider = $this->registry->resolve();
        $result = $provider->send(new SmsMessage(
            to: $validated['to'],
            body: $validated['message'] ?? 'iBIZ test SMS',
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
