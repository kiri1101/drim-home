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
            ->subject(__('notifications.reset_password.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.reset_password.intro'))
            ->action(__('notifications.reset_password.action'), $this->resetUrl($notifiable))
            ->line(__('notifications.reset_password.expiry', ['minutes' => $minutes]))
            ->line(__('notifications.reset_password.outro'));
    }

    /** The client's French page for choosing a new password (#223). */
    private function resetUrl(object $notifiable): string
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return $base.'/nouveau-mot-de-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
