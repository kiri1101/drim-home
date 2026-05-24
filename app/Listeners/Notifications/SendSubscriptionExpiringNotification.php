<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Subscriptions\SubscriptionExpiring;
use App\Notifications\SubscriptionExpiringNotification;

class SendSubscriptionExpiringNotification
{
    public function handle(SubscriptionExpiring $event): void
    {
        $event->subscription->user->notify(
            new SubscriptionExpiringNotification($event->subscription, $event->daysUntilExpiry),
        );
    }
}
