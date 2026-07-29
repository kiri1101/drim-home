<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells an agent their publishing rights are back.
 *
 * Explicit about the fact that nothing is republished automatically — restoring
 * access is a decision about the account, not an instruction to put previously
 * pulled listings back in front of renters, and the agent is the one who should
 * choose what still stands.
 */
class AgentPublishingRestoredNotification extends QueuedNotification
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
            ->subject('Your DrymHome publishing access is back')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Your account can publish listings again. Thank you for your patience while we reviewed it.')
            ->line('Any listings that were returned to draft are still there and were not deleted — publish the ones you still want live.');
    }
}
