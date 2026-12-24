<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PasswordChangedNotification extends QueuedNotification
{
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
