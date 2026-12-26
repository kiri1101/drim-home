<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\PlanAudience;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Listing\ListingQuotaService;

class SubscriptionExpiringNotification extends QueuedNotification
{
    public function __construct(
        private readonly UserSubscription $subscription,
        private readonly int $daysUntilExpiry,
    ) {}

    public function databaseType(object $notifiable): string
    {
        return 'subscription_expiring';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'subscription_id' => $this->subscription->uuid,
            'plan_uuid' => $this->subscription->plan->uuid,
            'plan_name' => $this->subscription->plan->name,
            'days_until_expiry' => $this->daysUntilExpiry,
            'ends_at' => $this->subscription->ends_at?->toIso8601String(),
            'listings_at_risk' => $this->listingsAtRisk($notifiable),
        ];
    }

    private function listingsAtRisk(object $notifiable): int
    {
        if (! $notifiable instanceof User || $this->subscription->plan->audience !== PlanAudience::AGENT) {
            return 0;
        }

        return app(ListingQuotaService::class)->listingsAtRiskOnLapse($notifiable);
    }
}
