<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Notification\NotificationTypeRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Base class for every notification the platform sends.
 *
 * Delivery is queued rather than performed inside the request that triggered it.
 * Notifications were synchronous by an explicit Phase 10 decision, taken when the
 * only channel was `database` (a single cheap insert) and the deployment ran no
 * worker. Both halves of that premise have changed: the deployment now runs a
 * worker, and mail is joining the channel list — third-party SMTP is exactly the
 * kind of slow, failure-prone I/O that must not sit on a user-facing request.
 *
 * The preference gate in {@see NotificationDispatcher}
 * stays synchronous on purpose, so the send/suppress decision is made against the
 * user's preferences at event time rather than whenever a worker reaches the job.
 *
 * After-commit dispatch is configured on the queue connection itself
 * (config/queue.php), not here — `Illuminate\Bus\Queueable` already declares the
 * `$afterCommit` property, and the connection-level setting covers every future
 * job rather than only the ones that remember to opt in.
 */
abstract class QueuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Total attempts before the job is written to `failed_jobs`. Deliberately
     * finite: a notification that cannot be delivered after three tries is a
     * problem to investigate, not to retry forever.
     */
    public int $tries = 3;

    /**
     * Seconds to wait between attempts. Escalating, because the usual causes of
     * a failed delivery (provider rate limit, transient outage) resolve on a
     * timescale of minutes rather than seconds. Laravel reuses the final value
     * for any attempt beyond the length of this array.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    /**
     * Where this notification goes.
     *
     * Registry-driven when the type is registered, so enabling push or email on
     * a notification type is an **admin config change rather than a deploy**.
     * `NotificationType.default_channels` had existed since Phase 12.5 — seeded,
     * returned by the API, and read by nothing that decided delivery. This is the
     * reader it was always missing.
     *
     * **A subclass that overrides `via()` never reaches this**, and that is the
     * mechanism, not an accident: the account-critical notifications (publishing
     * revoked, listings unpublished, password reset, email verification) declare
     * their own channels and are deliberately absent from the registry. An event
     * that stops someone trading, or that is the only way back into an account,
     * must not be silenceable by a preference. Under this design "has an explicit
     * via()" and "is not configurable" are the same fact.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $configured = method_exists($this, 'databaseType')
            ? app(NotificationTypeRegistry::class)->channelsFor($this->databaseType($notifiable))
            : null;

        // Null means the type is not registered; an empty array means an admin
        // has switched every channel off, which is a decision to respect.
        $channels = $configured ?? $this->defaultChannels();

        return array_values(array_filter(array_map(
            static fn (string $channel): ?string => NotificationChannel::tryFrom($channel)?->driver(),
            $channels,
        )));
    }

    /**
     * Channels to use when the registry has nothing to say. Overridden by
     * notifications that are registered but want a different starting point.
     *
     * @return list<string>
     */
    protected function defaultChannels(): array
    {
        return [NotificationChannel::Database->value];
    }
}
