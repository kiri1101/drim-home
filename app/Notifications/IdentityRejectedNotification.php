<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class IdentityRejectedNotification extends QueuedNotification
{
    public function __construct(
        private readonly string $reason,
        private readonly bool $canResubmit,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your DrymHome identity verification needs attention')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('We could not verify your identity with the documents you submitted.')
            ->line("**Reason given by our reviewer:** {$this->reason}");

        return $this->canResubmit
            ? $message
                ->line('You can submit again from your account once you have addressed the point above.')
                ->line('Make sure every image is in focus, uncropped, and that the name on the document matches your account.')
            : $message->line('You have reached the maximum number of attempts. Contact support if you believe this is a mistake.');
    }
}
