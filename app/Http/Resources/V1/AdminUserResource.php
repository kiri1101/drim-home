<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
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
            'created_at' => $this->created_at,
        ];
    }
}
