<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfDeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Push device-token registration/unregistration. A reinstall upserts the row.
 */
class DeviceTokenController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
            'device_name' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
        ]);

        $token = NtfDeviceToken::query()->updateOrCreate(
            ['platform' => $validated['platform'], 'device_token' => $validated['device_token']],
            [
                'user_id' => $validated['user_id'] ?? auth()->id(),
                'branch_id' => $validated['branch_id'] ?? null,
                'device_name' => $validated['device_name'] ?? null,
                'last_seen_at' => now(),
                'is_active' => true,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Device registered',
            'data' => ['id' => $token->id, 'platform' => $token->platform],
        ], 201);
    }

    public function unregister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:255'],
        ]);

        $updated = NtfDeviceToken::query()
            ->where('device_token', $validated['device_token'])
            ->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => "{$updated} device(s) unregistered.",
        ]);
    }
}
