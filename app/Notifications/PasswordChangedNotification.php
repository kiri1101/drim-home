<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Security notice sent after a password is set or reset.
 *
 * The point is the negative case: someone who did not do this needs to find out
 * while they can still act. Sent to the account's verified address, so it reaches
 * the real owner even when an attacker has just taken the password — the same
 * reasoning as the warning to the old address in the email-change flow (#78).
 */
class PasswordChangedNotification extends QueuedNotification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.password_changed.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.password_changed.intro'))
            ->line(__('notifications.password_changed.if_you'))
            ->line(__('notifications.password_changed.if_not'));
    }
}
