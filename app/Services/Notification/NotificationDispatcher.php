<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\User;
use Illuminate\Notifications\Notification;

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
