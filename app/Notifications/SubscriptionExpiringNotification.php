<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Listing\ListingQuotaService;

/**
 * In-app reminder that a paid subscription is approaching its expiry date.
 * Dispatched from a listener on {@see SubscriptionExpiring}.
 */
class SubscriptionExpiringNotification extends QueuedNotification
{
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
            'listings_at_risk' => $this->listingsAtRisk($notifiable),
        ];
    }

    /**
     * How many live listings this user loses if the plan lapses, or 0.
     *
     * The quota sweep (#101) takes down **all** of an over-limit agent's listings,
     * so an agent who does nothing after this reminder loses everything visible. A
     * warning three days out is what makes that defensible — losing three listings
     * with no notice is harsh; ignoring a warning is a choice.
     *
     * Scoped rather than blanket. Most expiring subscribers are already inside the
     * free allowance and lose nothing, and a warning that does not apply teaches
     * people to ignore the ones that do. Renters resolve to 0 — they have no
     * listing allowance at all.
     *
     * A number rather than a sentence: this is a database notification, so the
     * payload is data and the frontend owns the copy.
     */
    private function listingsAtRisk(object $notifiable): int
    {
        if (! $notifiable instanceof User) {
            return 0;
        }

        return app(ListingQuotaService::class)->listingsAtRiskOnLapse($notifiable);
    }
}
