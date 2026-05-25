<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Exceptions\Admin\AdminGuardException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\UpdatePreferenceRequest;
use App\Models\NotificationType;
use App\Services\Notification\NotificationPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    /**
     * The user's notification preferences: every active type with the user's
     * current mute state and whether it may be muted at all.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $muted = $user->notificationPreferences()
            ->where('is_muted', true)
            ->pluck('notification_type_id')
            ->all();

        $types = NotificationType::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->get()
            ->map(fn (NotificationType $type) => [
                'key' => $type->key,
                'name' => $type->name,
                'description' => $type->description,
                'category' => [
                    'value' => $type->category->value,
                    'label' => $type->category->label(),
                ],
                'is_mutable' => $type->category->isMutable(),
                'is_muted' => in_array($type->id, $muted, true),
            ]);

        return response()->json(['data' => $types]);
    }

    /**
     * Mute or unmute a notification type for the caller. Critical (security)
     * types cannot be muted.
     */
    public function update(UpdatePreferenceRequest $request, string $type): JsonResponse
    {
        $notificationType = NotificationType::query()->where('key', $type)->firstOrFail();
        $muted = $request->boolean('is_muted');

        if ($muted && ! $notificationType->category->isMutable()) {
            throw new AdminGuardException(
                'This notification type cannot be muted.',
                'NOTIFICATION_TYPE_NOT_MUTABLE',
            );
        }

        $this->preferences->setMuted($request->user(), $notificationType, $muted);

        return response()->json([
            'data' => [
                'key' => $notificationType->key,
                'is_muted' => $muted,
            ],
            'message' => 'Preference updated.',
        ]);
    }
}
