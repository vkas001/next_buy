<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Http\Resources\NtfNotificationResource;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The in-app notification feed. Defaults to the authenticated recipient's rows;
 * `?all=1` (admins, `notification:manage`) widens to the whole company.
 */
class NotificationFeedController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = NtfNotification::query()->orderByDesc('id');

        if ($request->boolean('all') && $this->canManage($request)) {
            // company-wide feed
        } else {
            $userId = auth()->id();
            $query->where(function (Builder $q) use ($userId): void {
                $q->where('notifiable_type', 'user')->where('notifiable_id', $userId);
            });
        }

        if ($request->boolean('unread_only')) {
            $query->unread();
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->input('category'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'unread' => (int) NtfNotification::query()
                ->where(fn (Builder $q) => $q->where('notifiable_type', 'user')->where('notifiable_id', auth()->id()))
                ->unread()
                ->count(),
            'data' => NtfNotificationResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function markRead(string $id): JsonResponse
    {
        $notification = NtfNotification::query()->findOrFail($id);
        $this->authorizeRecipient($notification);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['success' => true, 'data' => (new NtfNotificationResource($notification))->resolve()]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = NtfNotification::query()
            ->where('notifiable_type', 'user')
            ->where('notifiable_id', auth()->id())
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json(['success' => true, 'message' => "{$updated} notification(s) marked read."]);
    }

    private function authorizeRecipient(NtfNotification $notification): void
    {
        $userId = auth()->id();

        if ($notification->notifiable_type === 'user' && (int) $notification->notifiable_id === (int) $userId) {
            return;
        }

        abort_unless($this->canManage(request()), 403);
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && method_exists($user, 'can') && $user->can('notification:manage');
    }
}
