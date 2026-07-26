<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Notification\NotificationDispatcher;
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
}
