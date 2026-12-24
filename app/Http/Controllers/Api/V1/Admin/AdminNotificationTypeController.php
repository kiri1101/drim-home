<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateNotificationTypeRequest;
use App\Http\Resources\V1\NotificationTypeResource;
use App\Models\NotificationType;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationTypeRegistry;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AdminNotificationTypeController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private NotificationTypeRegistry $registry,
    ) {}

    #[Endpoint(title: 'List every notification type (active and disabled)')]
    public function index(): JsonResponse
    {
        $types = NotificationType::query()->orderBy('category')->get();

        return response()->json([
            'data' => NotificationTypeResource::collection($types),
        ]);
    }

    #[Endpoint(title: 'Edit a type\'s copy, category, or global on/off state')]
    public function update(UpdateNotificationTypeRequest $request, NotificationType $notificationType): JsonResponse
    {
        $changes = $request->validated();
        $notificationType->fill($changes)->save();

        $this->registry->forget();

        $this->audit->record(
            $request->user(),
            AuditAction::NotificationTypeUpdated->value,
            $notificationType,
            $changes,
        );

        return response()->json([
            'data' => new NotificationTypeResource($notificationType->fresh()),
            'message' => 'Notification type updated.',
        ]);
    }
}
