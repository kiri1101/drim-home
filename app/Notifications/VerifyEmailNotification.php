<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Notification\NotificationDispatcher;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * The email-address confirmation link sent at registration.
 *
 * The link targets the **API** route directly rather than a page in the SPA, and
 * that endpoint redirects to the frontend once it has verified. The alternative —
 * linking to the SPA and having it rebuild the API call from its own query string
 * — requires the frontend to reproduce the signed URL byte for byte; any
 * difference in parameter order or trailing slash invalidates the signature. This
 * way the signature is checked against exactly the URL that was signed, and the
 * link works from any inbox on any device without the SPA holding a token.
 *
 * Sent via `$user->notify()` directly rather than through
 * {@see NotificationDispatcher}: the dispatcher applies
 * the user's notification preferences, and nobody should be able to switch off the
 * message that lets them use their own account.
 */
class VerifyEmailNotification extends QueuedNotification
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
        $minutes = $this->expiryMinutes();

        return (new MailMessage)
            ->subject('Confirm your DrymHome email address')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Confirm this address to finish setting up your DrymHome account.')
            ->action('Confirm email address', $this->verificationUrl($notifiable))
            ->line("This link expires in {$minutes} minutes.")
            ->line('If you did not create a DrymHome account, no action is needed — the account cannot be used until this address is confirmed.');
    }

    /**
     * A temporary signed URL to the API verification route. The hash binds the
     * link to the address it was sent to, so a link issued before an address
     * change cannot verify the new one.
     */
    private function verificationUrl(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            Carbon::now()->addMinutes($this->expiryMinutes()),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );
    }

    private function expiryMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
