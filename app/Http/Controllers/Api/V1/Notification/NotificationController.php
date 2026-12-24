<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Http\Resources\V1\NotificationResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    #[Endpoint(title: 'List the authenticated user\'s notifications')]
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

    #[Endpoint(title: 'Mark a single notification read')]
    public function read(Request $request, string $notification): JsonResponse
    {
        $model = $request->user()->notifications()->findOrFail($notification);
        $model->markAsRead();

        return response()->json([
            'data' => new NotificationResource($model->fresh()),
            'message' => 'Notification marked as read.',
        ]);
    }

    #[Endpoint(title: 'Mark every notification read')]
    public function readAll(Request $request): JsonResponse
    {
        $marked = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'marked_read' => $marked,
        ]);
    }
}
