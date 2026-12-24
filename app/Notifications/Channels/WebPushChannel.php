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

class WebPushChannel
{
    public function __construct(private Container $container) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toWebPush')) {
            return;
        }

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
            Log::warning('Push subscription could not be queued', [
                'subscription_uuid' => $subscription->uuid,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    private function flush(WebPush $webPush): void
    {
        try {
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
