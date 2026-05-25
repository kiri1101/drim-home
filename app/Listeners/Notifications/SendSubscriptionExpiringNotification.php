<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Subscriptions\SubscriptionExpiring;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\Notification\NotificationDispatcher;

class SendSubscriptionExpiringNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(SubscriptionExpiring $event): void
    {
        $this->dispatcher->send(
            $event->subscription->user,
            new SubscriptionExpiringNotification($event->subscription, $event->daysUntilExpiry),
        );
    }
}
