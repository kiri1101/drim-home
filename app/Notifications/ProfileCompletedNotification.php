<?php

declare(strict_types=1);

namespace App\Notifications;

class ProfileCompletedNotification extends QueuedNotification
{
    public function databaseType(object $notifiable): string
    {
        return 'profile_completed';
    }

    public function toArray(object $notifiable): array
    {
        return [];
    }
}
