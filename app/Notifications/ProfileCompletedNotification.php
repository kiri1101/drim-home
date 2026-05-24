<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Grants\ProfileCompleted;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app confirmation that the user completed their profile and a reward grant
 * was issued. Co-exists with the grant-issuing listener on the same event.
 * Dispatched from a listener on {@see ProfileCompleted}.
 */
class ProfileCompletedNotification extends Notification
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'profile_completed';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
