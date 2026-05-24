<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\UserSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app reminder that a paid subscription is approaching its expiry date.
 * Dispatched from a listener on {@see SubscriptionExpiring}.
 */
class SubscriptionExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly UserSubscription $subscription,
        private readonly int $daysUntilExpiry,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Stable type slug stored in the `type` column, decoupled from the class
     * name so the frontend contract survives refactors.
     */
    public function databaseType(object $notifiable): string
    {
        return 'subscription_expiring';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'subscription_id' => $this->subscription->uuid,
            'plan_uuid' => $this->subscription->plan->uuid,
            'plan_name' => $this->subscription->plan->name,
            'days_until_expiry' => $this->daysUntilExpiry,
            'ends_at' => $this->subscription->ends_at?->toIso8601String(),
        ];
    }
}
