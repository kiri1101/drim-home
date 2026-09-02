<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Listing\ListingQuotaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin-facing view of a user — richer than UserResource: surfaces moderation
 * state (status, suspended flag), roles, identity verification, the full trust
 * breakdown, and active subscriptions when loaded.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_code' => $this->phone_code,
            'status' => $this->profile?->status?->value,
            'is_suspended' => $this->isSuspended(),
            'identity_verified' => $this->isIdentityVerified(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($role) => [
                'id' => $role->uuid,
                'name' => $role->name,
                'label' => $role->label,
            ])),
            'trust_score' => $this->whenLoaded('trustScore', fn () => $this->trustScore ? [
                'score' => (float) $this->trustScore->score,
                'total_reviews' => $this->trustScore->total_reviews,
                'avg_rating' => $this->trustScore->avg_rating !== null ? (float) $this->trustScore->avg_rating : null,
                'disputes_won' => $this->trustScore->disputes_won,
                'disputes_lost' => $this->trustScore->disputes_lost,
                'reports_against' => $this->trustScore->reports_against,
                'no_show_count' => $this->trustScore->no_show_count,
            ] : null),
            'subscriptions' => $this->whenLoaded('subscriptions', fn () => $this->subscriptions->map(fn ($subscription) => [
                'id' => $subscription->uuid,
                'plan' => $subscription->relationLoaded('plan') && $subscription->plan ? $subscription->plan->name : null,
                'status' => $subscription->status?->value,
                'ends_at' => $subscription->ends_at,
            ])),
            'listing_allowance' => $this->listingAllowance(),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * How the agent stands against their listing quota — **derived on read, never
     * stored**.
     *
     * A flag column would be a cached copy of a computed fact and would drift the
     * moment a quota changed or a subscription lapsed, with nothing to recompute
     * it. That is the same reasoning that rejected an `isVerified` boolean in #80:
     * a badge that can be wrong is worse than no badge, because it is trusted.
     *
     * `over_limit` is how an admin spots a grandfathered agent — above the
     * allowance, untouched by any sweep, and converging only as they choose to
     * unpublish something (#102).
     *
     * Null for non-agents, who have no allowance to be over.
     *
     * @return array{limit: int, active: int, over_limit: bool}|null
     */
    private function listingAllowance(): ?array
    {
        if (! $this->relationLoaded('roles') || ! $this->hasRole(UserRole::Agent->value)) {
            return null;
        }

        $quota = app(ListingQuotaService::class);
        $limit = $quota->limitFor($this->resource);

        /*
         * Prefer the eager-loaded count when the caller supplied one. The admin
         * index withCounts it precisely so this does not become an N+1 — one
         * quota resolution per row is already unavoidable, one extra COUNT per row
         * is not.
         */
        $active = $this->active_listings_count ?? $quota->activeListingCount($this->resource);

        return [
            'limit' => $limit,
            'active' => (int) $active,
            'over_limit' => $limit !== -1 && (int) $active > $limit,
        ];
    }
}
