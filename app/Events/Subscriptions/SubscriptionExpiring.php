<?php

declare(strict_types=1);

namespace App\Events\Subscriptions;

use App\Models\UserSubscription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired by `subscriptions:check-expiring` for every active paid subscription
 * whose `ends_at` falls inside the reminder window. Phase 10 (Notifications)
 * will register the listener that turns this into a user-facing reminder.
 */
class SubscriptionExpiring
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly UserSubscription $subscription,
        public readonly int $daysUntilExpiry,
    ) {}
}
