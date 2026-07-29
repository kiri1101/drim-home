<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Notification\NotificationDispatcher;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells a user their identity verification was rejected, and why.
 *
 * The reason has been persisted on the verification record since Phase 13, but
 * nothing ever delivered it — the user saw a status flip with no explanation and
 * no idea what to fix. For an agent that is worse than unhelpful: verification is
 * what unlocks publishing, so a silent rejection reads as the platform being
 * broken.
 *
 * Sent via `$user->notify()` directly rather than through
 * {@see NotificationDispatcher}, and mail-only, for the
 * same reasons as {@see EmailChangeRequestedNotification}: an account-blocking
 * decision must not be silenceable by a notification preference, and it has to
 * reach someone who is not logged in.
 */
class IdentityRejectedNotification extends QueuedNotification
{
    public function __construct(
        private readonly string $reason,
        private readonly bool $canResubmit,
    ) {}

    /**
     * @return array<int, string>
     */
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
