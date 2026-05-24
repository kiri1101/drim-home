<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Http\Resources\V1\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * List the authenticated user's notifications, newest first, with an
     * optional unread-only filter. The unread count rides along so the client
     * can render a badge without a second request.
     */
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $user = $request->user();
        $perPage = (int) $request->validated('per_page', 15);

        $query = $request->boolean('unread_only')
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query->paginate($perPage);

        $payload = NotificationResource::collection($notifications)->response()->getData(true);
        $payload['unread_count'] = $user->unreadNotifications()->count();

        return response()->json($payload);
    }

    /**
     * Mark a single notification read. Scoped through the user's own relation,
     * so another user's notification id resolves to a 404 rather than leaking
     * its existence.
     */
    public function read(Request $request, string $notification): JsonResponse
    {
        $model = $request->user()->notifications()->findOrFail($notification);
        $model->markAsRead();

        return response()->json([
            'data' => new NotificationResource($model->fresh()),
            'message' => 'Notification marked as read.',
        ]);
    }

    /**
     * Mark every unread notification read in one shot.
     */
    public function readAll(Request $request): JsonResponse
    {
        $marked = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'marked_read' => $marked,
        ]);
    }
}
