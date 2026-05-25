<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Single delivery gate for user notifications. Listeners send through here
 * instead of calling $user->notify() directly, so every notification is checked
 * against the type registry + the user's preferences first. The type key is read
 * from the notification's own databaseType() — no slug duplication at call sites.
 */
class NotificationDispatcher
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    public function send(User $user, Notification $notification): void
    {
        $typeKey = method_exists($notification, 'databaseType')
            ? $notification->databaseType($user)
            : $notification::class;

        if ($this->preferences->isAllowed($user, $typeKey)) {
            $user->notify($notification);
        }
    }
}
