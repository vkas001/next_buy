<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-notifiable channel preferences (opt-out). Absence of a row = enabled.
 */
class NotificationSettingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = NtfSetting::query();

        if ($request->filled('notifiable_type')) {
            $query->where('notifiable_type', (string) $request->input('notifiable_type'));
        }

        if ($request->filled('notifiable_id')) {
            $query->where('notifiable_id', (int) $request->input('notifiable_id'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->get()->map(fn (NtfSetting $s): array => [
                'id' => $s->id,
                'notifiable_type' => $s->notifiable_type,
                'notifiable_id' => $s->notifiable_id,
                'category' => $s->category,
                'channel' => $s->channel,
                'enabled' => (bool) $s->enabled,
            ])->all(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notifiable_type' => ['required', 'string', 'max:120'],
            'notifiable_id' => ['required', 'integer'],
            'category' => ['required', 'string', 'max:40'],
            'channel' => ['required', 'string', 'max:40'],
            'enabled' => ['required', 'boolean'],
        ]);

        $setting = NtfSetting::query()->updateOrCreate(
            [
                'notifiable_type' => $validated['notifiable_type'],
                'notifiable_id' => $validated['notifiable_id'],
                'category' => $validated['category'],
                'channel' => $validated['channel'],
            ],
            ['enabled' => $validated['enabled']],
        );

        return response()->json([
            'success' => true,
            'message' => 'Notification preference saved',
            'data' => [
                'id' => $setting->id,
                'category' => $setting->category,
                'channel' => $setting->channel,
                'enabled' => (bool) $setting->enabled,
            ],
        ]);
    }
}
