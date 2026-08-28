<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Contracts\Container\Container;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Delivers a notification to every browser a user has registered (#115).
 *
 * The third channel alongside `database` and `mail`. It matters most for the
 * notifications whose value decays fastest — a visit outcome, a plan about to
 * lapse, a login from a new device — which until now landed only in an inbox.
 */
class WebPushChannel
{
    /*
     * The client is resolved lazily rather than injected, because constructing it
     * validates the VAPID keypair and throws when there is none. Injecting it
     * would run that check *before* the configured() guard below — so an
     * environment without keys would fail at container resolution, taking down
     * every other channel on the notification with it.
     *
     * Resolution still goes through the container, so a test double binds exactly
     * as it would for a constructor dependency.
     */
    public function __construct(private Container $container) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toWebPush')) {
            return;
        }

        /*
         * An environment with no keypair degrades to "no push" rather than
         * throwing. A notification usually has more than one channel, and an
         * exception here would fail the whole send — taking the mail down with
         * it because push was not configured. The quiet channel is the right
         * failure.
         */
        if (! $this->configured()) {
            return;
        }

        $subscriptions = $notifiable->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $message = $notification->toWebPush($notifiable);

        if (! $message instanceof WebPushMessage) {
            return;
        }

        $payload = json_encode($message->toArray(), JSON_THROW_ON_ERROR);
        $webPush = $this->container->make(WebPush::class);

        foreach ($subscriptions as $subscription) {
            $this->queue($webPush, $subscription, $payload);
        }

        $this->flush($webPush);
    }

    private function queue(WebPush $webPush, PushSubscription $subscription, string $payload): void
    {
        try {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                ]),
                $payload,
            );
        } catch (Throwable $e) {
            // A malformed row cannot be fixed by retrying, and must not stop the
            // user's other devices from being notified.
            Log::warning('Push subscription could not be queued', [
                'subscription_uuid' => $subscription->uuid,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send the batch, then act on what came back.
     *
     * **404 and 410 are the only reasons to delete.** They mean the browser
     * dropped the subscription — the user cleared site data, uninstalled the app,
     * revoked permission — so retrying is a growing pile of guaranteed failures.
     *
     * Every other failure is the push service having a bad day. Deleting on those
     * would silently unsubscribe users during an outage, and they would never know
     * to re-enable it.
     */
    private function flush(WebPush $webPush): void
    {
        try {
            /*
             * Returns a Generator, not an array — reports arrive as each request
             * completes rather than after the whole batch. `foreach` handles it,
             * but anything expecting an array (a test double included) will trip
             * the declared return type.
             */
            $reports = $webPush->flush();
        } catch (Throwable $e) {
            Log::warning('Web push flush failed', ['reason' => $e->getMessage()]);

            return;
        }

        foreach ($reports as $report) {
            if ($report->isSuccess()) {
                continue;
            }

            if ($report->isSubscriptionExpired()) {
                PushSubscription::query()->where('endpoint', $report->getEndpoint())->delete();

                continue;
            }

            Log::info('Push delivery failed but the subscription looks alive', [
                'endpoint' => $report->getEndpoint(),
                'reason' => $report->getReason(),
            ]);
        }
    }

    private function configured(): bool
    {
        return (string) config('webpush.vapid.public_key') !== ''
            && (string) config('webpush.vapid.private_key') !== '';
    }
}
