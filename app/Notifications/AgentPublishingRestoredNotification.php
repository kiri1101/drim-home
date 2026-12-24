<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AgentPublishingRestoredNotification extends QueuedNotification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your DrymHome publishing access is back')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Your account can publish listings again. Thank you for your patience while we reviewed it.')
            ->line('Any listings that were returned to draft are still there and were not deleted — publish the ones you still want live.');
    }
}
