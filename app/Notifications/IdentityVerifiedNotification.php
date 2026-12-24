<?php

declare(strict_types=1);

namespace App\Notifications;

class IdentityVerifiedNotification extends QueuedNotification
{
    public function databaseType(object $notifiable): string
    {
        return 'identity_verified';
    }

    public function toArray(object $notifiable): array
    {
        return [];
    }
}
