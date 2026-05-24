<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Grants\IdentityVerified;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app confirmation that the user's identity verification was approved and a
 * reward grant issued. Co-exists with the grant-issuing listener on the same
 * event; the reward amount stays out of the payload (the frontend renders the
 * reward copy) until the Phase 12 config registry can supply it.
 * Dispatched from a listener on {@see IdentityVerified}.
 */
class IdentityVerifiedNotification extends Notification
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
        return 'identity_verified';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
