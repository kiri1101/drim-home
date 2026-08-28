<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\NotificationType;
use App\Models\User;
use App\Models\UserNotificationPreference;

/**
 * Resolves whether a given notification type may be delivered to a user, and
 * persists user mute preferences. The delivery gate ({@see NotificationDispatcher})
 * consults isAllowed() before writing any notification row.
 */
class NotificationPreferenceService
{
    public function __construct(private NotificationTypeRegistry $registry) {}

    /**
     * A type is deliverable unless an admin has globally disabled it or the user
     * has muted it. Unknown/unregistered types are permissive (never silently
     * dropped) — every shipped type is seeded, so this only guards new emitters
     * that haven't been registered yet.
     */
    public function isAllowed(User $user, string $typeKey): bool
    {
        // Through the registry so the type row is read once per send rather
        // than twice — via() asks the same question moments later.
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

    /**
     * Set (upsert) a user's mute flag for a type.
     */
    public function setMuted(User $user, NotificationType $type, bool $muted): UserNotificationPreference
    {
        return UserNotificationPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'notification_type_id' => $type->id],
            ['is_muted' => $muted],
        );
    }
}
