<?php

declare(strict_types=1);

namespace App\Events\Subscriptions;

use App\Models\UserSubscription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubscriptionExpiring
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly UserSubscription $subscription,
        public readonly int $daysUntilExpiry,
    ) {}
}
