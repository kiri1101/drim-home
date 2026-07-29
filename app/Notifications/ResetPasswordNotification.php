<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * The password-reset link.
 *
 * Unlike the verification and email-change links, this one targets the **SPA**
 * rather than the API. Those flows could complete themselves the moment the link
 * was opened; this one cannot — the user still has to choose a new password, so
 * the link has to land somewhere with a form on it.
 *
 * The credential is the broker's token, not a URL signature. That difference is
 * load-bearing: a signed URL stays valid until it expires and can be replayed by
 * anyone who obtains it, whereas the token row is consumed on use. For a link
 * that grants control of an account, single-use is the property that matters.
 */
class ResetPasswordNotification extends QueuedNotification
{
    public function __construct(private readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('Reset your DrymHome password')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('We received a request to reset the password on your DrymHome account.')
            ->action('Choose a new password', $this->resetUrl($notifiable))
            ->line("This link expires in {$minutes} minutes and can only be used once.")
            ->line('If you did not ask for this, you can ignore this email — your password has not changed.');
    }

    private function resetUrl(object $notifiable): string
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return $base.'/auth/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
