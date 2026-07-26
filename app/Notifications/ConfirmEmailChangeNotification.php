<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Sent to the **new** address when an email change is requested.
 *
 * Delivered as an on-demand notification rather than through `$user->notify()`,
 * because the user's own mail route is still the old address — the whole point is
 * that `users.email` has not moved yet.
 */
class ConfirmEmailChangeNotification extends QueuedNotification
{
    public function __construct(private readonly User $user) {}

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
            ->subject('Confirm your new DrymHome email address')
            ->greeting("Hello {$this->user->first_name},")
            ->line('You asked to use this address for your DrymHome account. Confirm it to complete the change.')
            ->action('Confirm this address', $this->confirmUrl())
            ->line("This link expires in {$minutes} minutes.")
            ->line('Until you confirm, your account keeps its current address and nothing changes.');
    }

    /**
     * The hash is taken over the *pending* address, so the link dies the moment
     * the pending change is cancelled or replaced — no revocation list needed.
     */
    private function confirmUrl(): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.change.confirm',
            Carbon::now()->addMinutes($this->expiryMinutes()),
            [
                'id' => $this->user->getKey(),
                'hash' => sha1((string) $this->user->pending_email),
            ],
        );
    }

    private function expiryMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
