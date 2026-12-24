<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Services\Notification\NotificationTypeRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class QueuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function via(object $notifiable): array
    {
        $configured = method_exists($this, 'databaseType')
            ? app(NotificationTypeRegistry::class)->channelsFor($this->databaseType($notifiable))
            : null;

        $channels = $configured ?? $this->defaultChannels();

        return array_values(array_filter(array_map(
            static fn (string $channel): ?string => NotificationChannel::tryFrom($channel)?->driver(),
            $channels,
        )));
    }

    protected function defaultChannels(): array
    {
        return [NotificationChannel::Database->value];
    }
}
