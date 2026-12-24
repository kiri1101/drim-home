<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\NotificationType;
use App\Models\User;
use App\Models\UserNotificationPreference;

class NotificationPreferenceService
{
    public function __construct(private NotificationTypeRegistry $registry) {}

    public function isAllowed(User $user, string $typeKey): bool
    {
        $type = $this->registry->find($typeKey);

        if ($type === null) {
            return true;
        }

        if (! $type->is_active) {
            return false;
        }

        $muted = UserNotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('notification_type_id', $type->id)
            ->value('is_muted');

        return ! $muted;
    }

    public function setMuted(User $user, NotificationType $type, bool $muted): UserNotificationPreference
    {
        return UserNotificationPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'notification_type_id' => $type->id],
            ['is_muted' => $muted],
        );
    }
}
